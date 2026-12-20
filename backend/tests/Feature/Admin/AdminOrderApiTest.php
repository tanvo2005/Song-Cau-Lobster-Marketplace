<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AuditAction;
use App\Enums\RoleCode;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Order\OrderTestSupport;
use Tests\TestCase;

class AdminOrderApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    public function test_admin_can_monitor_orders_readonly_with_audit_only_on_detail_and_zero_pii(): void
    {
        $seeded = $this->seedAcceptedAgreement();

        // Create an order as Trader
        Sanctum::actingAs($seeded['trader']);
        $createRes = $this->postJson('/api/v1/orders', [
            'rfq_id' => $seeded['rfq']->id,
        ])->assertCreated();
        $orderId = (int) $createRes->json('data.id');
        $orderCode = (string) $createRes->json('data.code');

        // Non-admin cannot access /v1/admin/orders
        $this->getJson('/api/v1/admin/orders')->assertForbidden();
        $this->getJson("/api/v1/admin/orders/{$orderId}")->assertForbidden();

        // Admin cannot call order write endpoints (regression)
        $admin = $this->makeUser(RoleCode::Admin);
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/orders', ['rfq_id' => $seeded['rfq']->id])->assertForbidden();
        $this->postJson("/api/v1/orders/{$orderId}/confirm")->assertForbidden();
        $this->postJson("/api/v1/orders/{$orderId}/cancel", ['reason' => 'Không được phép'])->assertForbidden();
        $this->putJson("/api/v1/orders/{$orderId}/settlement", ['actual_weight_kg' => '40.000', 'final_unit_price' => 1500000])->assertForbidden();
        $this->postJson("/api/v1/orders/{$orderId}/payments", ['method' => 'cash', 'amount' => 1000000])->assertForbidden();

        Model::preventLazyLoading(true);
        try {
            // List orders -> 0 audit logs
            $list = $this->getJson("/api/v1/admin/orders?order_status=pending_confirmation&code={$orderCode}");
            $list->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.code', $orderCode)
                ->assertJsonPath('data.0.order_status', 'pending_confirmation')
                ->assertJsonPath('data.0.payment_status', 'unpaid')
                ->assertJsonPath('data.0.settlement_status', 'not_started');

            $this->assertSame(
                0,
                AuditLog::query()->where('action', AuditAction::OrderAdminView->value)->count()
            );

            // Detail -> 1 audit log + no PII (phone/email/address/user_id)
            $detail = $this->getJson("/api/v1/admin/orders/{$orderId}");
            $detail->assertOk()
                ->assertJsonPath('data.id', $orderId)
                ->assertJsonPath('data.code', $orderCode)
                ->assertJsonStructure([
                    'data' => [
                        'id',
                        'code',
                        'order_status',
                        'payment_status',
                        'settlement_status',
                        'buyer_display_name',
                        'seller_farm_name',
                        'settlement',
                        'payments',
                        'events',
                    ],
                ]);

            $payloadJson = (string) json_encode($detail->json('data'));
            $this->assertStringNotContainsString($seeded['trader']->email, $payloadJson);
            $this->assertStringNotContainsString($seeded['trader']->phone, $payloadJson);
            $this->assertStringNotContainsString($seeded['farm']->phone, $payloadJson);
            $this->assertStringNotContainsString($seeded['farm']->address, $payloadJson);
            $this->assertArrayNotHasKey('buyer_id', $detail->json('data'));
            $this->assertArrayNotHasKey('seller_user_id', $detail->json('data'));
            $this->assertArrayNotHasKey('cancelled_by', $detail->json('data'));

            $audit = AuditLog::query()
                ->where('action', AuditAction::OrderAdminView->value)
                ->where('entity_id', $orderId)
                ->first();
            $this->assertNotNull($audit);
            $this->assertSame($admin->id, $audit->actor_user_id);
            $this->assertEquals(['order_id' => $orderId, 'admin_id' => $admin->id], $audit->new_values);

            // Invalid ID -> 404
            $this->getJson('/api/v1/admin/orders/abc')->assertNotFound();
            $this->getJson('/api/v1/admin/orders/999999')->assertNotFound();
        } finally {
            Model::preventLazyLoading(false);
        }
    }
}
