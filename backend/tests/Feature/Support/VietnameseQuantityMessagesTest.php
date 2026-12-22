<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\RoleCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Order\OrderTestSupport;
use Tests\TestCase;

final class VietnameseQuantityMessagesTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    public function test_backend_error_timeline_and_notification_messages_format_kg_in_vietnamese_while_keeping_decimal_json(): void
    {
        $seeded = $this->seedAcceptedAgreement();
        $listing = $seeded['listing'];
        $farmer = $seeded['farmer'];
        $trader = $seeded['trader'];
        $rfq = $seeded['rfq'];
        $admin = $this->makeUser(RoleCode::Admin);
        $customer = $this->makeUser(RoleCode::Customer);

        // 1. Admin RFQ timeline summary formats quotation quantity as "40,5 kg" (not "40.500 kg") while JSON stays "40.500"
        Sanctum::actingAs($admin);
        $adminRfqRes = $this->getJson("/api/v1/admin/rfqs/{$rfq->id}");
        $adminRfqRes->assertOk()
            ->assertJsonPath('data.quotations.0.quantity_kg', '40.500');

        $timelineSummaries = array_column($adminRfqRes->json('data.timeline') ?? [], 'summary');
        $joinedSummaries = implode(' | ', $timelineSummaries);
        $this->assertStringContainsString('40,5 kg', $joinedSummaries);
        $this->assertStringNotContainsString('40.500 kg', $joinedSummaries);

        // 2. B2C purchase request notification body formats "3,5 kg" (not "3.500 kg") while JSON stays "3.500"
        Sanctum::actingAs($customer);
        $this->postJson('/api/v1/purchase-requests', [
            'listing_id' => $listing->id,
            'quantity_kg' => '3.500',
            'contact_name' => 'Khách lẻ Sông Cầu',
            'contact_phone' => '0905123456',
        ])->assertCreated()
            ->assertJsonPath('data.quantity_kg', '3.500');

        $notif = DB::table('notifications')
            ->where('notifiable_id', $farmer->id)
            ->where('type', 'b2c.purchase_request.created')
            ->orderByDesc('created_at')
            ->first();
        $this->assertNotNull($notif);
        $notifData = json_decode((string) $notif->data, true);
        $this->assertStringContainsString('3,5 kg', (string) ($notifData['body'] ?? ''));
        $this->assertStringNotContainsString('3.500 kg', (string) ($notifData['body'] ?? ''));

        // 3. Order create insufficient stock (409) formats available stock as "25,5 kg" (not "25.500 kg")
        $listing->available_quantity_kg = '25.500';
        $listing->save();

        Sanctum::actingAs($trader);
        $orderRes = $this->postJson('/api/v1/orders', ['rfq_id' => $rfq->id]);
        $orderRes->assertConflict();
        $this->assertStringContainsString('25,5 kg', (string) $orderRes->json('message'));
        $this->assertStringNotContainsString('25.500 kg', (string) $orderRes->json('message'));
    }
}
