<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RoleCode;
use App\Enums\SettlementStatus;
use App\Enums\SupplyListingStatus;
use App\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class OrderLifecycleApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        parent::tearDown();
    }

    private function createOrderViaApi(string $availableKg = '50.000', string $agreedKg = '50.000'): array
    {
        $ctx = $this->seedAcceptedAgreement(availableKg: $availableKg, agreedKg: $agreedKg);
        Sanctum::actingAs($ctx['trader']);
        $res = $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id])->assertCreated();
        $ctx['order'] = Order::findOrFail((int) $res->json('data.id'));

        return $ctx;
    }

    public function test_list_and_show_orders_scoped_by_role_with_filters_no_n_plus_1_and_404_for_outsiders(): void
    {
        $ctx1 = $this->createOrderViaApi('100.000', '30.000');
        $ctx2 = $this->createOrderViaApi('100.000', '20.000');

        Model::preventLazyLoading(true);

        // TRADER 1 sees only order 1
        Sanctum::actingAs($ctx1['trader']);
        $this->getJson('/api/v1/orders?order_status=pending_confirmation&payment_status=unpaid&settlement_status=not_started')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ctx1['order']->id)
            ->assertJsonPath('data.0.viewer_side', 'buyer');

        // FARMER 1 sees only order 1
        Sanctum::actingAs($ctx1['farmer']);
        $this->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ctx1['order']->id)
            ->assertJsonPath('data.0.viewer_side', 'seller');

        // Show detail & outsider 404 + invalid ID 404
        $this->getJson('/api/v1/orders/'.$ctx1['order']->id)->assertOk()->assertJsonPath('data.code', $ctx1['order']->code);
        $this->getJson('/api/v1/orders/'.$ctx2['order']->id)->assertNotFound();
        $this->getJson('/api/v1/orders/abc')->assertNotFound();
        $this->getJson('/api/v1/orders/0')->assertNotFound();

        // Wrong roles 403
        $customer = $this->makeUser(RoleCode::Customer);
        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/orders')->assertForbidden();
    }

    public function test_full_order_state_machine_confirm_start_deliver_complete_respects_br20_and_br22(): void
    {
        $ctx = $this->createOrderViaApi('100.000', '40.000');
        $orderId = $ctx['order']->id;

        // Trader cannot confirm or start (403)
        Sanctum::actingAs($ctx['trader']);
        $this->postJson("/api/v1/orders/{$orderId}/confirm")->assertForbidden();
        $this->postJson("/api/v1/orders/{$orderId}/start")->assertForbidden();
        // Cannot skip directly to deliver
        $this->postJson("/api/v1/orders/{$orderId}/deliver")->assertStatus(409);

        // Farmer confirms -> confirmed (row_version = 2)
        Sanctum::actingAs($ctx['farmer']);
        $this->postJson("/api/v1/orders/{$orderId}/confirm")
            ->assertOk()
            ->assertJsonPath('data.order_status', 'confirmed')
            ->assertJsonPath('data.row_version', 2);

        // Farmer starts -> in_progress (row_version = 3)
        $this->postJson("/api/v1/orders/{$orderId}/start")
            ->assertOk()
            ->assertJsonPath('data.order_status', 'in_progress')
            ->assertJsonPath('data.row_version', 3);

        // Trader marks delivered -> delivered (row_version = 4)
        Sanctum::actingAs($ctx['trader']);
        $this->postJson("/api/v1/orders/{$orderId}/deliver")
            ->assertOk()
            ->assertJsonPath('data.order_status', 'delivered')
            ->assertJsonPath('data.row_version', 4);

        // Complete blocked 409 because settlement_status is not confirmed (BR22)
        $this->postJson("/api/v1/orders/{$orderId}/complete")->assertStatus(409);

        // Cancel blocked 409 after delivered
        $this->postJson("/api/v1/orders/{$orderId}/cancel", ['reason' => 'Muốn hủy sau khi đã giao'])->assertStatus(409);

        // Simulate settlement confirmed (BR20: payment_status remains unpaid -> still allowed to complete!)
        DB::table('orders')->where('id', $orderId)->update([
            'settlement_status' => SettlementStatus::Confirmed->value,
        ]);

        $this->postJson("/api/v1/orders/{$orderId}/complete")
            ->assertOk()
            ->assertJsonPath('data.order_status', 'completed')
            ->assertJsonPath('data.payment_status', PaymentStatus::Unpaid->value)
            ->assertJsonPath('data.settlement_status', SettlementStatus::Confirmed->value)
            ->assertJsonPath('data.row_version', 5);

        $this->assertNotNull(Order::findOrFail($orderId)->completed_at);
        $this->assertSame(5, DB::table('order_events')->where('order_id', $orderId)->count());
    }

    public function test_cancel_before_delivered_requires_reason_restores_stock_reopens_sold_out_and_enforces_pk_locks(): void
    {
        $ctx = $this->createOrderViaApi('50.000', '50.000');
        $orderId = $ctx['order']->id;

        // Listing was auto-marked sold_out with 0.000 kg
        $ctx['listing']->refresh();
        $this->assertSame('0.000', $ctx['listing']->available_quantity_kg);
        $this->assertSame(SupplyListingStatus::SoldOut, $ctx['listing']->status);

        Sanctum::actingAs($ctx['trader']);
        // Missing / too short reason -> 422
        $this->postJson("/api/v1/orders/{$orderId}/cancel", ['reason' => 'abc'])->assertStatus(422);

        $forUpdateQueries = [];
        DB::listen(static function ($query) use (&$forUpdateQueries): void {
            if (stripos($query->sql, 'for update') !== false) {
                $forUpdateQueries[] = strtolower($query->sql);
            }
        });

        $this->postJson("/api/v1/orders/{$orderId}/cancel", ['reason' => 'Hai bên thống nhất hủy đơn không phạt'])
            ->assertOk()
            ->assertJsonPath('data.order_status', OrderStatus::Cancelled->value)
            ->assertJsonPath('data.cancel_reason', 'Hai bên thống nhất hủy đơn không phạt')
            ->assertJsonPath('data.row_version', 2);

        // Stock restored & sold_out reopened to open!
        $ctx['listing']->refresh();
        $this->assertSame('50.000', $ctx['listing']->available_quantity_kg);
        $this->assertSame(SupplyListingStatus::Open, $ctx['listing']->status);

        // Lock contract: orders PK -> supply_listings PK, zero range locks
        $this->assertCount(2, $forUpdateQueries);
        $this->assertStringContainsString('`orders`.`id` = ?', $forUpdateQueries[0]);
        $this->assertStringContainsString('`supply_listings`.`id` = ?', $forUpdateQueries[1]);
        foreach ($forUpdateQueries as $sql) {
            $this->assertStringNotContainsString('order by', $sql);
        }

        // Cannot cancel twice
        $this->postJson("/api/v1/orders/{$orderId}/cancel", ['reason' => 'Thử hủy lại lần 2'])->assertStatus(409);
    }
}
