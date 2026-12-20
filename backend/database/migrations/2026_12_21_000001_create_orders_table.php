<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('rfq_id');
            $table->unsignedBigInteger('quotation_id');
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('buyer_id');
            $table->unsignedBigInteger('seller_farm_id');
            $table->unsignedBigInteger('seller_user_id');
            $table->unsignedSmallInteger('species_id');
            $table->unsignedSmallInteger('size_grade_id')->nullable();

            // Snapshot điều kiện thỏa thuận (BR15)
            $table->decimal('agreed_quantity_kg', 12, 3);
            $table->decimal('agreed_unit_price', 15, 0);
            $table->string('delivery_terms', 500)->nullable();
            $table->string('payment_terms', 500)->nullable();
            $table->date('expected_delivery_date')->nullable();

            // 3 trục trạng thái độc lập (BR20)
            $table->string('order_status', 25)->default('pending_confirmation');
            $table->string('payment_status', 15)->default('unpaid');
            $table->string('settlement_status', 25)->default('not_started');

            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->unsignedInteger('row_version')->default(1);
            $table->timestamps();

            $table->unique('code', 'uq_orders_code');
            $table->unique('quotation_id', 'uq_orders_quotation');
            $table->index(['buyer_id', 'order_status', 'created_at'], 'idx_orders_buyer');
            $table->index(['seller_farm_id', 'order_status', 'created_at'], 'idx_orders_seller');
            $table->index(['order_status', 'payment_status', 'settlement_status'], 'idx_orders_admin');

            $table->foreign('rfq_id', 'fk_ord_rfq')->references('id')->on('rfqs');
            $table->foreign('quotation_id', 'fk_ord_quote')->references('id')->on('quotations');
            $table->foreign('listing_id', 'fk_ord_listing')->references('id')->on('supply_listings');
            $table->foreign('buyer_id', 'fk_ord_buyer')->references('id')->on('users');
            $table->foreign('seller_farm_id', 'fk_ord_farm')->references('id')->on('farms');
            $table->foreign('seller_user_id', 'fk_ord_seller')->references('id')->on('users');
            $table->foreign('species_id', 'fk_ord_species')->references('id')->on('lobster_species');
            $table->foreign('size_grade_id', 'fk_ord_size')->references('id')->on('size_grades');
            $table->foreign('cancelled_by', 'fk_ord_canceller')->references('id')->on('users');
        });

        DB::statement(
            "ALTER TABLE orders ADD CONSTRAINT ck_ord_status CHECK (order_status IN ('pending_confirmation','confirmed','in_progress','delivered','completed','cancelled'))"
        );
        DB::statement(
            "ALTER TABLE orders ADD CONSTRAINT ck_ord_pay CHECK (payment_status IN ('unpaid','partial','paid','disputed'))"
        );
        DB::statement(
            "ALTER TABLE orders ADD CONSTRAINT ck_ord_settle CHECK (settlement_status IN ('not_started','pending_confirmation','confirmed','disputed'))"
        );
        DB::statement(
            'ALTER TABLE orders ADD CONSTRAINT ck_ord_vals CHECK (agreed_quantity_kg > 0 AND agreed_unit_price > 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
