<?php

declare(strict_types=1);

namespace Tests\Feature\Notification;

use App\Enums\RoleCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Order\OrderTestSupport;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    public function test_lifecycle_events_create_notifications_and_api_supports_unread_read_and_idor_protection(): void
    {
        $seeded = $this->seedAcceptedAgreement();
        $customer = $this->makeUser(RoleCode::Customer);
        $otherUser = $this->makeUser(RoleCode::Customer);

        // Unauthenticated -> 401
        $this->getJson('/api/v1/notifications')->assertUnauthorized();

        // Trigger B2C purchase request -> farmer receives notification
        Sanctum::actingAs($customer);
        $prRes = $this->postJson('/api/v1/purchase-requests', [
            'listing_id' => $seeded['listing']->id,
            'quantity_kg' => '2.500',
            'contact_name' => 'Anh Minh',
            'contact_phone' => '0905999888',
        ])->assertCreated();
        $prId = (int) $prRes->json('data.id');

        // Trigger Order creation -> farmer receives notification
        Sanctum::actingAs($seeded['trader']);
        $this->postJson('/api/v1/orders', [
            'rfq_id' => $seeded['rfq']->id,
        ])->assertCreated();

        // Farmer checks unread count and notifications list
        Sanctum::actingAs($seeded['farmer']);
        $this->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2);

        $list = $this->getJson('/api/v1/notifications?unread=1');
        $list->assertOk()->assertJsonCount(2, 'data');

        $firstId = (string) $list->json('data.0.id');
        $this->assertNotEmpty($firstId);

        // Outsider cannot mark farmer's notification read -> 404
        Sanctum::actingAs($otherUser);
        $this->postJson("/api/v1/notifications/{$firstId}/read")->assertNotFound();

        // Farmer marks 1 read, unread count drops to 1
        Sanctum::actingAs($seeded['farmer']);
        $this->postJson("/api/v1/notifications/{$firstId}/read")
            ->assertOk()
            ->assertJsonPath('data.id', $firstId);

        $this->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);

        // Farmer marks all read, unread count becomes 0
        $this->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.marked_count', 1);

        $this->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        // Farmer responds to B2C -> customer receives notification
        $this->postJson("/api/v1/purchase-requests/{$prId}/respond", [
            'response_note' => 'Tôm có sẵn, sáng mai giao tại bến nhé.',
        ])->assertOk();

        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);
    }
}
