<?php

declare(strict_types=1);

namespace Tests\Feature\B2c;

use App\Enums\AuditAction;
use App\Enums\RoleCode;
use App\Models\AuditLog;
use App\Models\Rfq;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Order\OrderTestSupport;
use Tests\TestCase;

class PurchaseRequestApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    public function test_b2c_lifecycle_is_strictly_separated_from_rfq_and_enforces_idor(): void
    {
        $seeded = $this->seedAcceptedAgreement();
        $customer = $this->makeUser(RoleCode::Customer);
        $otherCustomer = $this->makeUser(RoleCode::Customer);
        $otherFarmer = $this->makeUser(RoleCode::Farmer);
        $admin = $this->makeUser(RoleCode::Admin);

        // TRADER and ADMIN blocked (403)
        Sanctum::actingAs($seeded['trader']);
        $this->postJson('/api/v1/purchase-requests', [])->assertForbidden();
        $this->getJson('/api/v1/purchase-requests')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/purchase-requests')->assertForbidden();

        // CUSTOMER cannot create B2B RFQ (BR25)
        Sanctum::actingAs($customer);
        $this->postJson('/api/v1/rfqs', [
            'listing_id' => $seeded['listing']->id,
            'requested_quantity_kg' => '2.000',
        ])->assertForbidden();

        $rfqCountBefore = Rfq::query()->count();

        // CUSTOMER creates B2C purchase request
        $createRes = $this->postJson('/api/v1/purchase-requests', [
            'listing_id' => $seeded['listing']->id,
            'quantity_kg' => '3.500',
            'contact_name' => 'Nguyễn Văn Khách',
            'contact_phone' => '0905123456',
            'note' => 'Mua về nấu tiệc cuối tuần',
        ]);
        $createRes->assertCreated()
            ->assertJsonPath('data.status', 'new')
            ->assertJsonPath('data.quantity_kg', '3.500')
            ->assertJsonPath('data.contact_name', 'Nguyễn Văn Khách');

        $prId = (int) $createRes->json('data.id');
        // No B2B RFQ created & no stock deducted
        $this->assertSame($rfqCountBefore, Rfq::query()->count());
        $this->assertSame('100.000', $seeded['listing']->fresh()->available_quantity_kg);

        // Outsider customer & outsider farmer get 404
        Sanctum::actingAs($otherCustomer);
        $this->getJson("/api/v1/purchase-requests/{$prId}")->assertNotFound();
        $this->postJson("/api/v1/purchase-requests/{$prId}/cancel")->assertNotFound();

        Sanctum::actingAs($otherFarmer);
        $this->getJson("/api/v1/purchase-requests/{$prId}")->assertNotFound();

        // Seller FARMER views, responds, and closes without N+1
        Sanctum::actingAs($seeded['farmer']);
        Model::preventLazyLoading(true);
        try {
            $this->getJson('/api/v1/purchase-requests?status=new')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $prId);

            $this->postJson("/api/v1/purchase-requests/{$prId}/view")
                ->assertOk()
                ->assertJsonPath('data.status', 'viewed');

            $this->postJson("/api/v1/purchase-requests/{$prId}/respond", [
                'response_note' => 'Tôm còn tươi sống, anh ghé bến lúc 8h sáng nhé.',
            ])->assertOk()
                ->assertJsonPath('data.status', 'responded')
                ->assertJsonPath('data.response_note', 'Tôm còn tươi sống, anh ghé bến lúc 8h sáng nhé.');

            $this->postJson("/api/v1/purchase-requests/{$prId}/close")
                ->assertOk()
                ->assertJsonPath('data.status', 'closed');
        } finally {
            Model::preventLazyLoading(false);
        }

        // Customer cannot cancel after responded/closed -> 409
        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/purchase-requests/{$prId}/cancel")->assertConflict();

        // Customer creates second request and cancels while new
        $second = $this->postJson('/api/v1/purchase-requests', [
            'listing_id' => $seeded['listing']->id,
            'quantity_kg' => '1.500',
            'contact_name' => 'Nguyễn Văn Khách',
            'contact_phone' => '0905123456',
        ])->assertCreated();
        $secondId = (int) $second->json('data.id');

        $this->postJson("/api/v1/purchase-requests/{$secondId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertTrue(AuditLog::query()->where('action', AuditAction::PurchaseRequestCreate->value)->exists());
        $this->assertTrue(AuditLog::query()->where('action', AuditAction::PurchaseRequestRespond->value)->exists());
        $this->assertTrue(AuditLog::query()->where('action', AuditAction::PurchaseRequestClose->value)->exists());
        $this->assertTrue(AuditLog::query()->where('action', AuditAction::PurchaseRequestCancel->value)->exists());
    }
}
