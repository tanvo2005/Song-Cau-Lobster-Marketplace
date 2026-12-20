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

final class OrderSettlementApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    private function createInProgressOrder(): array
    {
        $ctx = $this->seedAcceptedAgreement('100.000', '40.000', 1500000);
        Sanctum::actingAs($ctx['trader']);
        $res = $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id])->assertCreated();
        $orderId = (int) $res->json('data.id');

        Sanctum::actingAs($ctx['farmer']);
        $this->postJson("/api/v1/orders/{$orderId}/confirm")->assertOk();
        $this->postJson("/api/v1/orders/{$orderId}/start")->assertOk();

        $ctx['order'] = Order::findOrFail($orderId);

        return $ctx;
    }

    public function test_order_settlements_table_has_db_generated_final_amount_column(): void
    {
        $this->assertTrue(Schema::hasTable('order_settlements'));
        $createSql = (string) (DB::selectOne('SHOW CREATE TABLE order_settlements')->{'Create Table'} ?? '');
        $this->assertStringContainsString('uq_settle_order', $createSql);
        $this->assertStringContainsString('GENERATED ALWAYS AS', $createSql);
        $this->assertStringContainsString('ck_settle_vals', $createSql);
    }

    public function test_record_settlement_computes_db_generated_final_amount_with_positive_and_negative_adjustment(): void
    {
        $ctx = $this->createInProgressOrder();
        $orderId = $ctx['order']->id;

        Sanctum::actingAs($ctx['farmer']);

        // Record actual weight 39.250 kg * 1,500,000 + (-250,000) = 58,875,000 - 250,000 = 58,625,000
        $res = $this->putJson("/api/v1/orders/{$orderId}/settlement", [
            'actual_weight_kg' => '39.250',
            'final_unit_price' => 1500000,
            'adjustment_amount' => -250000,
            'adjustment_note' => 'Giảm trừ 250.000 đ hao hụt vận chuyển',
        ]);

        $res->assertOk()
            ->assertJsonPath('data.actual_weight_kg', '39.250')
            ->assertJsonPath('data.final_unit_price', 1500000)
            ->assertJsonPath('data.adjustment_amount', -250000)
            ->assertJsonPath('data.final_amount', 58625000)
            ->assertJsonPath('data.revision_no', 1);

        $ctx['order']->refresh();
        $this->assertSame('pending_confirmation', $ctx['order']->settlement_status->value);

        // Verify DB generated column matches exactly
        $dbFinal = DB::table('order_settlements')->where('order_id', $orderId)->value('final_amount');
        $this->assertSame('58625000', (string) $dbFinal);

        // Verify event snapshot and audit
        $this->assertDatabaseHas('order_events', [
            'order_id' => $orderId,
            'dimension' => 'settlement',
            'event_type' => 'settlement.recorded',
            'to_status' => 'pending_confirmation',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.settlement.record',
            'entity_type' => 'order_settlement',
        ]);

        // GET settlement by trader returns exact DB values
        Sanctum::actingAs($ctx['trader']);
        $this->getJson("/api/v1/orders/{$orderId}/settlement")
            ->assertOk()
            ->assertJsonPath('data.final_amount', 58625000);
    }

    public function test_settlement_blocks_negative_final_amount_wrong_order_status_and_outsiders(): void
    {
        // Pending confirmation order cannot record settlement -> 409
        $ctxPending = $this->seedAcceptedAgreement();
        Sanctum::actingAs($ctxPending['trader']);
        $orderIdPending = (int) $this->postJson('/api/v1/orders', ['rfq_id' => $ctxPending['rfq']->id])->json('data.id');

        $this->putJson("/api/v1/orders/{$orderIdPending}/settlement", [
            'actual_weight_kg' => '20.000',
            'final_unit_price' => 1000000,
        ])->assertStatus(409);

        // Negative final_amount -> 422
        $ctx = $this->createInProgressOrder();
        Sanctum::actingAs($ctx['farmer']);
        $this->putJson("/api/v1/orders/{$ctx['order']->id}/settlement", [
            'actual_weight_kg' => '1.000',
            'final_unit_price' => 100000,
            'adjustment_amount' => -200000,
        ])->assertStatus(422);

        // Outsider receives 404
        $outsider = $this->makeUser(RoleCode::Trader);
        Sanctum::actingAs($outsider);
        $this->getJson("/api/v1/orders/{$ctx['order']->id}/settlement")->assertNotFound();
        $this->putJson("/api/v1/orders/{$ctx['order']->id}/settlement", [
            'actual_weight_kg' => '20.000',
            'final_unit_price' => 1000000,
        ])->assertNotFound();
    }
}
