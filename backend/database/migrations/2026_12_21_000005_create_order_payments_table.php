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
        Schema::create('order_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('declared_by');
            $table->string('method', 15);
            $table->decimal('amount', 15, 0);
            $table->dateTime('paid_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 10)->default('declared');
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['order_id', 'status'], 'idx_pay_order');
            $table->foreign('order_id', 'fk_pay_order')->references('id')->on('orders');
            $table->foreign('declared_by', 'fk_pay_declarer')->references('id')->on('users');
            $table->foreign('confirmed_by', 'fk_pay_confirmer')->references('id')->on('users');
        });

        DB::statement("ALTER TABLE order_payments ADD CONSTRAINT ck_pay_method CHECK (method IN ('cash','bank_transfer','other'))");
        DB::statement("ALTER TABLE order_payments ADD CONSTRAINT ck_pay_status CHECK (status IN ('declared','confirmed','disputed'))");
        DB::statement('ALTER TABLE order_payments ADD CONSTRAINT ck_pay_amount CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payments');
    }
};
