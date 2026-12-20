<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class OrderSettlementConfirmationApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    private function createOrderWithRecordedSettlement(): array
    {
        $ctx = $this->seedAcceptedAgreement('100.000', '40.000', 1500000);
        Sanctum::actingAs($ctx['trader']);
        $orderId = (int) $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id])->json('data.id');

        Sanctum::actingAs($ctx['farmer']);
        $this->postJson("/api/v1/orders/{$orderId}/confirm")->assertOk();
        $this->postJson("/api/v1/orders/{$orderId}/start")->assertOk();
        $this->postJson("/api/v1/orders/{$orderId}/deliver")->assertOk();
        $this->putJson("/api/v1/orders/{$orderId}/settlement", [
            'actual_weight_kg' => '39.500',
            'final_unit_price' => 1500000,
            'adjustment_amount' => 0,
        ])->assertOk();

        $ctx['order'] = Order::findOrFail($orderId);

        return $ctx;
    }

    public function test_settlement_confirmations_table_matches_schema(): void
    {
        $this->assertTrue(Schema::hasTable('settlement_confirmations'));
        $sql = (string) (DB::selectOne('SHOW CREATE TABLE settlement_confirmations')->{'Create Table'} ?? '');
        $this->assertStringContainsString('uq_sconf', $sql);
        $this->assertStringContainsString('ck_sconf_party', $sql);
        $this->assertStringContainsString('ck_sconf_decision', $sql);
    }

    public function test_both_parties_confirming_same_revision_completes_settlement_and_editing_afterward_bumps_revision_requiring_reconfirmation(): void
    {
        $ctx = $this->createOrderWithRecordedSettlement();
        $orderId = $ctx['order']->id;

        // Farmer confirms revision 1 -> still pending_confirmation (only 1 party)
        Sanctum::actingAs($ctx['farmer']);
        $this->postJson("/api/v1/orders/{$orderId}/settlement/confirm")
            ->assertOk()
            ->assertJsonPath('data.revision_no', 1);

        $this->assertSame('pending_confirmation', Order::findOrFail($orderId)->settlement_status->value);

        // Farmer cannot confirm revision 1 twice -> 409
        $this->postJson("/api/v1/orders/{$orderId}/settlement/confirm")->assertStatus(409);

        // Trader confirms revision 1 -> BOTH confirmed -> settlement_status = confirmed!
        Sanctum::actingAs($ctx['trader']);
        $this->postJson("/api/v1/orders/{$orderId}/settlement/confirm")->assertOk();
        $this->assertSame('confirmed', Order::findOrFail($orderId)->settlement_status->value);

        // Edit after confirmation WITHOUT adjustment_note -> 422 (BR26)
        Sanctum::actingAs($ctx['farmer']);
        $this->putJson("/api/v1/orders/{$orderId}/settlement", [
            'actual_weight_kg' => '39.000',
            'final_unit_price' => 1500000,
            'adjustment_amount' => 0,
        ])->assertStatus(422);

        // Edit WITH adjustment_note -> revision_no = 2, settlement_status resets to pending_confirmation
        $this->putJson("/api/v1/orders/{$orderId}/settlement", [
            'actual_weight_kg' => '39.000',
            'final_unit_price' => 1500000,
            'adjustment_amount' => -100000,
            'adjustment_note' => 'Cân lại lần 2 trừ 0.5 kg nước',
        ])->assertOk()
            ->assertJsonPath('data.revision_no', 2)
            ->assertJsonPath('data.final_amount', 58400000);

        $this->assertSame('pending_confirmation', Order::findOrFail($orderId)->settlement_status->value);

        // Both parties can now confirm revision 2
        $this->postJson("/api/v1/orders/{$orderId}/settlement/confirm")->assertOk();
        Sanctum::actingAs($ctx['trader']);
        $this->postJson("/api/v1/orders/{$orderId}/settlement/confirm")->assertOk();
        $this->assertSame('confirmed', Order::findOrFail($orderId)->settlement_status->value);

        // Revisions endpoint returns history of revision 1 and 2 with snapshots & confirmations
        $this->getJson("/api/v1/orders/{$orderId}/settlement/revisions")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.revision_no', 1)
            ->assertJsonPath('data.1.revision_no', 2);
    }

    public function test_disputing_settlement_requires_reason_sets_disputed_and_can_be_resolved_by_new_revision(): void
    {
        $ctx = $this->createOrderWithRecordedSettlement();
        $orderId = $ctx['order']->id;

        Sanctum::actingAs($ctx['trader']);
        $this->postJson("/api/v1/orders/{$orderId}/settlement/dispute", ['note' => 'sai'])->assertStatus(422);
        $this->postJson("/api/v1/orders/{$orderId}/settlement/dispute", ['note' => 'Khối lượng cân lệch 1.5 kg so với phiếu cân'])
            ->assertOk();

        $this->assertSame('disputed', Order::findOrFail($orderId)->settlement_status->value);

        // Farmer revises with explanation -> revision 2, pending_confirmation
        Sanctum::actingAs($ctx['farmer']);
        $this->putJson("/api/v1/orders/{$orderId}/settlement", [
            'actual_weight_kg' => '38.000',
            'final_unit_price' => 1500000,
            'adjustment_amount' => 0,
            'adjustment_note' => 'Điều chỉnh đúng theo phiếu cân thực tế 38 kg',
        ])->assertOk()
            ->assertJsonPath('data.revision_no', 2);

        $this->assertSame('pending_confirmation', Order::findOrFail($orderId)->settlement_status->value);
    }
}
