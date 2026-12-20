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
        Schema::create('purchase_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('seller_farm_id');
            $table->decimal('quantity_kg', 12, 3);
            $table->string('contact_name', 120);
            $table->string('contact_phone', 20);
            $table->string('note', 1000)->nullable();
            $table->string('status', 15)->default('new');
            $table->string('response_note', 1000)->nullable();
            $table->unsignedBigInteger('responded_by')->nullable();
            $table->dateTime('responded_at')->nullable();
            $table->timestamps();

            $table->unique('code', 'uq_preq_code');
            $table->index(['customer_id', 'created_at'], 'idx_preq_customer');
            $table->index(['seller_farm_id', 'status', 'created_at'], 'idx_preq_seller');

            $table->foreign('customer_id', 'fk_preq_customer')->references('id')->on('users');
            $table->foreign('listing_id', 'fk_preq_listing')->references('id')->on('supply_listings');
            $table->foreign('seller_farm_id', 'fk_preq_farm')->references('id')->on('farms');
            $table->foreign('responded_by', 'fk_preq_resp')->references('id')->on('users');
        });

        DB::statement("ALTER TABLE purchase_requests ADD CONSTRAINT ck_preq_status CHECK (status IN ('new','viewed','responded','closed','cancelled'))");
        DB::statement('ALTER TABLE purchase_requests ADD CONSTRAINT ck_preq_qty CHECK (quantity_kg > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_requests');
    }
};
