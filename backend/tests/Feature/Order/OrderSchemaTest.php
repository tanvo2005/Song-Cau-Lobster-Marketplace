<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Models\Order;
use App\Models\OrderEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

final class OrderSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_orders_and_order_events_tables_match_schema_contract(): void
    {
        $this->assertTrue(Schema::hasTable('orders'));
        $this->assertTrue(Schema::hasTable('order_events'));

        $orderColumns = Schema::getColumnListing('orders');
        $expectedOrderColumns = [
            'id', 'code', 'rfq_id', 'quotation_id', 'listing_id', 'buyer_id',
            'seller_farm_id', 'seller_user_id', 'species_id', 'size_grade_id',
            'agreed_quantity_kg', 'agreed_unit_price', 'delivery_terms', 'payment_terms',
            'expected_delivery_date', 'order_status', 'payment_status', 'settlement_status',
            'cancelled_by', 'cancel_reason', 'cancelled_at', 'completed_at',
            'row_version', 'created_at', 'updated_at',
        ];
        foreach ($expectedOrderColumns as $column) {
            $this->assertContains($column, $orderColumns, "Missing orders column: {$column}");
        }

        $eventColumns = Schema::getColumnListing('order_events');
        $expectedEventColumns = [
            'id', 'order_id', 'dimension', 'event_type', 'from_status', 'to_status',
            'actor_user_id', 'payload', 'note', 'created_at',
        ];
        foreach ($expectedEventColumns as $column) {
            $this->assertContains($column, $eventColumns, "Missing order_events column: {$column}");
        }
        $this->assertNotContains('updated_at', $eventColumns);

        $createOrdersSql = (string) (DB::selectOne('SHOW CREATE TABLE orders')->{'Create Table'} ?? '');
        $this->assertStringContainsString('uq_orders_code', $createOrdersSql);
        $this->assertStringContainsString('uq_orders_quotation', $createOrdersSql);
        $this->assertStringContainsString('idx_orders_buyer', $createOrdersSql);
        $this->assertStringContainsString('idx_orders_seller', $createOrdersSql);
        $this->assertStringContainsString('idx_orders_admin', $createOrdersSql);
        $this->assertStringContainsString('ck_ord_status', $createOrdersSql);
        $this->assertStringContainsString('ck_ord_pay', $createOrdersSql);
        $this->assertStringContainsString('ck_ord_settle', $createOrdersSql);
        $this->assertStringContainsString('ck_ord_vals', $createOrdersSql);

        $createEventsSql = (string) (DB::selectOne('SHOW CREATE TABLE order_events')->{'Create Table'} ?? '');
        $this->assertStringContainsString('idx_oevt_order', $createEventsSql);
        $this->assertStringContainsString('ck_oevt_dim', $createEventsSql);
    }

    public function test_order_event_model_is_immutable(): void
    {
        $event = new OrderEvent;
        $event->exists = true;
        $event->note = 'mutated';

        $this->expectException(LogicException::class);
        $event->save();
    }

    public function test_order_model_protects_system_columns_from_mass_assignment(): void
    {
        $order = new Order;
        $fillable = $order->getFillable();

        foreach (['code', 'order_status', 'payment_status', 'settlement_status', 'row_version', 'buyer_id', 'seller_farm_id'] as $protected) {
            $this->assertNotContains($protected, $fillable, "Column {$protected} must not be mass assignable");
        }
    }
}
