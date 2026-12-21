<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Enums\RfqStatus;
use App\Enums\RoleCode;
use App\Enums\SupplyListingStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class OrderCreateApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    public function test_trader_creates_order_from_accepted_agreement_deducting_stock_and_recording_event_and_audit(): void
    {
        $ctx = $this->seedAcceptedAgreement(availableKg: '100.000', agreedKg: '40.500', agreedPrice: 1500000);
        Sanctum::actingAs($ctx['trader']);

        $response = $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id]);

        $response->assertCreated()
            ->assertJsonPath('data.rfq_id', $ctx['rfq']->id)
            ->assertJsonPath('data.quotation_id', $ctx['quotation']->id)
            ->assertJsonPath('data.agreed_quantity_kg', '40.500')
            ->assertJsonPath('data.agreed_unit_price', 1500000)
            ->assertJsonPath('data.estimated_total_vnd', 60750000)
            ->assertJsonPath('data.order_status', 'pending_confirmation')
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.settlement_status', 'not_started')
            ->assertJsonPath('data.row_version', 1);

        $ctx['listing']->refresh();
        $this->assertSame('59.500', $ctx['listing']->available_quantity_kg);
        $this->assertSame(SupplyListingStatus::Open, $ctx['listing']->status);

        $orderId = $response->json('data.id');
        $this->assertDatabaseHas('order_events', [
            'order_id' => $orderId,
            'dimension' => 'order',
            'event_type' => 'order.created',
            'to_status' => 'pending_confirmation',
            'actor_user_id' => $ctx['trader']->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $ctx['trader']->id,
            'action' => 'order.create',
            'entity_type' => 'order',
            'entity_id' => $orderId,
        ]);
    }

    public function test_farmer_can_create_order_and_exact_stock_deduction_marks_listing_sold_out(): void
    {
        $ctx = $this->seedAcceptedAgreement(availableKg: '50.000', agreedKg: '50.000', agreedPrice: 1400000);
        Sanctum::actingAs($ctx['farmer']);

        $response = $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id]);

        $response->assertCreated();
        $ctx['listing']->refresh();
        $this->assertSame('0.000', $ctx['listing']->available_quantity_kg);
        $this->assertSame(SupplyListingStatus::SoldOut, $ctx['listing']->status);
    }

    public function test_second_order_creation_for_same_agreement_returns_409(): void
    {
        $ctx = $this->seedAcceptedAgreement();
        Sanctum::actingAs($ctx['trader']);

        $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id])->assertCreated();

        Sanctum::actingAs($ctx['farmer']);
        $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id])
            ->assertStatus(409);

        $this->assertSame(1, DB::table('orders')->where('quotation_id', $ctx['quotation']->id)->count());
    }

    public function test_out_of_stock_returns_409_citing_remaining_kg_and_keeps_rfq_accepted(): void
    {
        $ctx = $this->seedAcceptedAgreement(availableKg: '25.250', agreedKg: '40.000');
        Sanctum::actingAs($ctx['trader']);

        $response = $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id]);

        $response->assertStatus(409);
        $this->assertStringContainsString('25,25 kg', (string) $response->json('message'));

        $ctx['rfq']->refresh();
        $this->assertSame(RfqStatus::Accepted, $ctx['rfq']->status);
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_non_accepted_rfq_returns_409_and_outsider_returns_404_and_wrong_role_returns_403(): void
    {
        $ctxQuoted = $this->seedAcceptedAgreement(rfqStatus: RfqStatus::Quoted);
        Sanctum::actingAs($ctxQuoted['trader']);
        $this->postJson('/api/v1/orders', ['rfq_id' => $ctxQuoted['rfq']->id])->assertStatus(409);

        $ctxAccepted = $this->seedAcceptedAgreement();
        $otherTrader = $this->makeUser(RoleCode::Trader);
        Sanctum::actingAs($otherTrader);
        $this->postJson('/api/v1/orders', ['rfq_id' => $ctxAccepted['rfq']->id])->assertNotFound();

        $customer = $this->makeUser(RoleCode::Customer);
        Sanctum::actingAs($customer);
        $this->postJson('/api/v1/orders', ['rfq_id' => $ctxAccepted['rfq']->id])->assertForbidden();

        $admin = $this->makeUser(RoleCode::Admin);
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/orders', ['rfq_id' => $ctxAccepted['rfq']->id])->assertForbidden();
    }

    public function test_lock_contract_enforces_pk_only_lock_order_rfqs_listings_quotations(): void
    {
        $ctx = $this->seedAcceptedAgreement();
        Sanctum::actingAs($ctx['trader']);

        $forUpdateQueries = [];
        DB::listen(static function ($query) use (&$forUpdateQueries): void {
            if (stripos($query->sql, 'for update') !== false) {
                $forUpdateQueries[] = strtolower($query->sql);
            }
        });

        $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id])->assertCreated();

        $this->assertCount(3, $forUpdateQueries);
        $this->assertStringContainsString('`rfqs`.`id` = ?', $forUpdateQueries[0]);
        $this->assertStringContainsString('`supply_listings`.`id` = ?', $forUpdateQueries[1]);
        $this->assertStringContainsString('`quotations`.`id` = ?', $forUpdateQueries[2]);

        foreach ($forUpdateQueries as $sql) {
            $this->assertStringNotContainsString('order by', $sql);
        }
    }
}
