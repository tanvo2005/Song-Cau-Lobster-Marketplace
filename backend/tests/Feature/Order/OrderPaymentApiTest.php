<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Enums\RoleCode;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class OrderPaymentApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    private function createOrder(string $agreedKg = '40.000', int $agreedPrice = 1500000): array
    {
        $ctx = $this->seedAcceptedAgreement('100.000', $agreedKg, $agreedPrice);
        Sanctum::actingAs($ctx['trader']);
        $orderId = (int) $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id])->json('data.id');
        $ctx['order'] = Order::findOrFail($orderId);

        return $ctx;
    }

    public function test_order_payments_table_matches_schema_and_has_no_card_or_bank_account_columns(): void
    {
        $this->assertTrue(Schema::hasTable('order_payments'));
        $columns = Schema::getColumnListing('order_payments');
        $this->assertNotContains('updated_at', $columns);
        foreach (['card_number', 'cvv', 'bank_account', 'account_number', 'gateway'] as $forbidden) {
            $this->assertNotContains($forbidden, $columns);
        }

        $sql = (string) (DB::selectOne('SHOW CREATE TABLE order_payments')->{'Create Table'} ?? '');
        $this->assertStringContainsString('idx_pay_order', $sql);
        $this->assertStringContainsString('ck_pay_method', $sql);
        $this->assertStringContainsString('ck_pay_status', $sql);
        $this->assertStringContainsString('ck_pay_amount', $sql);
    }

    public function test_offline_payment_declare_counterparty_confirm_and_independent_payment_status_lifecycle(): void
    {
        $ctx = $this->createOrder('40.000', 1500000); // 60,000,000 VND
        $orderId = $ctx['order']->id;

        Sanctum::actingAs($ctx['trader']);
        // Invalid method (e.g. online/card) -> 422
        $this->postJson("/api/v1/orders/{$orderId}/payments", [
            'method' => 'credit_card',
            'amount' => 1000000,
        ])->assertStatus(422);

        // Declare 30,000,000 via bank_transfer
        $p1 = $this->postJson("/api/v1/orders/{$orderId}/payments", [
            'method' => 'bank_transfer',
            'amount' => 30000000,
            'note' => 'Chuyển khoản trực tiếp đợt 1',
        ])->assertCreated()
            ->assertJsonPath('data.method', 'bank_transfer')
            ->assertJsonPath('data.status', 'declared');

        $p1Id = (int) $p1->json('data.id');
        $this->assertSame('unpaid', Order::findOrFail($orderId)->payment_status->value);

        // Self-confirm forbidden -> 409
        $this->postJson("/api/v1/orders/{$orderId}/payments/{$p1Id}/confirm")->assertStatus(409);

        // Counterparty (farmer) confirms -> partial (while order_status still pending_confirmation - BR20)
        Sanctum::actingAs($ctx['farmer']);
        $this->postJson("/api/v1/orders/{$orderId}/payments/{$p1Id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        $order = Order::findOrFail($orderId);
        $this->assertSame('partial', $order->payment_status->value);
        $this->assertSame('pending_confirmation', $order->order_status->value);

        // Cannot confirm twice -> 409
        $this->postJson("/api/v1/orders/{$orderId}/payments/{$p1Id}/confirm")->assertStatus(409);

        // Second payment 30,000,000 cash -> confirmed -> paid
        Sanctum::actingAs($ctx['trader']);
        $p2Id = (int) $this->postJson("/api/v1/orders/{$orderId}/payments", [
            'method' => 'cash',
            'amount' => 30000000,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($ctx['farmer']);
        $this->postJson("/api/v1/orders/{$orderId}/payments/{$p2Id}/confirm")->assertOk();

        $this->assertSame('paid', Order::findOrFail($orderId)->payment_status->value);

        // List payments returns summary + 2 payments
        $this->getJson("/api/v1/orders/{$orderId}/payments")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('summary.target_total_vnd', 60000000)
            ->assertJsonPath('summary.confirmed_total_vnd', 60000000)
            ->assertJsonPath('summary.remaining_vnd', 0)
            ->assertJsonPath('summary.payment_status', 'paid');
    }

    public function test_dispute_sets_disputed_settlement_change_recalculates_and_outsider_gets_404(): void
    {
        $ctx = $this->createOrder('40.000', 1500000);
        $orderId = $ctx['order']->id;

        Sanctum::actingAs($ctx['farmer']);
        $this->postJson("/api/v1/orders/{$orderId}/confirm")->assertOk();
        $this->postJson("/api/v1/orders/{$orderId}/start")->assertOk();

        // Trader declares 60M, Farmer confirms -> paid
        Sanctum::actingAs($ctx['trader']);
        $p1Id = (int) $this->postJson("/api/v1/orders/{$orderId}/payments", [
            'method' => 'other',
            'amount' => 60000000,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($ctx['farmer']);
        $this->postJson("/api/v1/orders/{$orderId}/payments/{$p1Id}/confirm")->assertOk();
        $this->assertSame('paid', Order::findOrFail($orderId)->payment_status->value);

        // Settlement increases final_amount to 75,000,000 -> payment_status recalculates to partial!
        $this->putJson("/api/v1/orders/{$orderId}/settlement", [
            'actual_weight_kg' => '50.000',
            'final_unit_price' => 1500000,
            'adjustment_amount' => 0,
        ])->assertOk();
        $this->assertSame('partial', Order::findOrFail($orderId)->payment_status->value);

        // New payment disputed -> payment_status = disputed
        Sanctum::actingAs($ctx['trader']);
        $p2Id = (int) $this->postJson("/api/v1/orders/{$orderId}/payments", [
            'method' => 'cash',
            'amount' => 15000000,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($ctx['farmer']);
        $this->postJson("/api/v1/orders/{$orderId}/payments/{$p2Id}/dispute", ['note' => 'Chưa nhận đủ tiền mặt'])
            ->assertOk()
            ->assertJsonPath('data.status', 'disputed');
        $this->assertSame('disputed', Order::findOrFail($orderId)->payment_status->value);

        // Outsider receives 404
        $outsider = $this->makeUser(RoleCode::Trader);
        Sanctum::actingAs($outsider);
        $this->getJson("/api/v1/orders/{$orderId}/payments")->assertNotFound();
    }
}
