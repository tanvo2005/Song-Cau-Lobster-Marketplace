<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Enums\RoleCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class OrderEventsApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        parent::tearDown();
    }

    public function test_returns_unified_chronological_timeline_across_order_settlement_and_payment_without_n_plus_1(): void
    {
        $ctx = $this->seedAcceptedAgreement('100.000', '40.000', 1500000);
        Sanctum::actingAs($ctx['trader']);
        $orderId = (int) $this->postJson('/api/v1/orders', ['rfq_id' => $ctx['rfq']->id])->json('data.id');

        Sanctum::actingAs($ctx['farmer']);
        $this->postJson("/api/v1/orders/{$orderId}/confirm")->assertOk();
        $this->postJson("/api/v1/orders/{$orderId}/start")->assertOk();
        $this->putJson("/api/v1/orders/{$orderId}/settlement", [
            'actual_weight_kg' => '39.500',
            'final_unit_price' => 1500000,
            'adjustment_amount' => 0,
        ])->assertOk();

        Sanctum::actingAs($ctx['trader']);
        $this->postJson("/api/v1/orders/{$orderId}/payments", [
            'method' => 'cash',
            'amount' => 59250000,
        ])->assertCreated();

        Model::preventLazyLoading(true);

        $res = $this->getJson("/api/v1/orders/{$orderId}/events")->assertOk();
        $events = $res->json('data');
        $this->assertCount(5, $events);
        $this->assertSame('order.created', $events[0]['event_type']);
        $this->assertSame('settlement.recorded', $events[3]['event_type']);
        $this->assertSame('payment.declared', $events[4]['event_type']);
        $this->assertNotEmpty($events[0]['label']);

        // Filter by dimension=payment
        $this->getJson("/api/v1/orders/{$orderId}/events?dimension=payment")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.dimension', 'payment');

        // Outsider gets 404
        $outsider = $this->makeUser(RoleCode::Trader);
        Sanctum::actingAs($outsider);
        $this->getJson("/api/v1/orders/{$orderId}/events")->assertNotFound();
    }
}
