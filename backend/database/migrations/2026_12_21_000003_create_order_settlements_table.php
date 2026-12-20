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
        Schema::create('order_settlements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->decimal('actual_weight_kg', 12, 3)->nullable();
            $table->decimal('final_unit_price', 15, 0)->nullable();
            $table->decimal('adjustment_amount', 15, 0)->default(0);
            $table->string('adjustment_note', 500)->nullable();
            $table->dateTime('weighed_at')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->unsignedSmallInteger('revision_no')->default(1);
            $table->timestamps();

            $table->unique('order_id', 'uq_settle_order');
            $table->foreign('order_id', 'fk_settle_order')->references('id')->on('orders');
            $table->foreign('recorded_by', 'fk_settle_recorder')->references('id')->on('users');
        });

        DB::statement(
            'ALTER TABLE order_settlements ADD COLUMN final_amount DECIMAL(17,0) GENERATED ALWAYS AS (ROUND(actual_weight_kg * final_unit_price, 0) + adjustment_amount) STORED AFTER adjustment_note'
        );
        DB::statement(
            'ALTER TABLE order_settlements ADD CONSTRAINT ck_settle_vals CHECK ((actual_weight_kg IS NULL OR actual_weight_kg >= 0) AND (final_unit_price IS NULL OR final_unit_price >= 0))'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('order_settlements');
    }
};
