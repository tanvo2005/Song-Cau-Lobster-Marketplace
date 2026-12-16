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
        Schema::create('rfqs', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('buyer_id');
            $table->unsignedBigInteger('seller_farm_id');
            $table->unsignedSmallInteger('species_id');
            $table->unsignedSmallInteger('size_grade_id')->nullable();
            $table->decimal('requested_quantity_kg', 12, 3);
            $table->decimal('target_unit_price', 15, 0)->nullable();
            $table->date('needed_by_date')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->string('note', 1000)->nullable();
            $table->string('status', 15)->default('new');
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->unique('code', 'uq_rfq_code');
            $table->index(['buyer_id', 'status', 'created_at'], 'idx_rfq_buyer');
            $table->index(['seller_farm_id', 'status', 'created_at'], 'idx_rfq_seller');
            $table->index('listing_id', 'idx_rfq_listing');

            $table->foreign('listing_id', 'fk_rfq_listing')
                ->references('id')
                ->on('supply_listings');
            $table->foreign('buyer_id', 'fk_rfq_buyer')
                ->references('id')
                ->on('users');
            $table->foreign('seller_farm_id', 'fk_rfq_farm')
                ->references('id')
                ->on('farms');
            $table->foreign('species_id', 'fk_rfq_species')
                ->references('id')
                ->on('lobster_species');
            $table->foreign('size_grade_id', 'fk_rfq_size')
                ->references('id')
                ->on('size_grades');
        });

        DB::statement(
            "ALTER TABLE rfqs ADD CONSTRAINT ck_rfq_status CHECK (status IN ('new','sent','responding','quoted','accepted','rejected','expired','cancelled'))"
        );
        DB::statement(
            'ALTER TABLE rfqs ADD CONSTRAINT ck_rfq_qty CHECK (requested_quantity_kg > 0)'
        );
        DB::statement(
            'ALTER TABLE rfqs ADD CONSTRAINT ck_rfq_target_price CHECK (target_unit_price IS NULL OR target_unit_price > 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('rfqs');
    }
};
