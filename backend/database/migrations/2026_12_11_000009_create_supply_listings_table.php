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
        Schema::create('supply_listings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('farm_id');
            $table->unsignedBigInteger('raft_id')->nullable();
            $table->unsignedSmallInteger('species_id');
            $table->unsignedSmallInteger('size_grade_id');
            $table->unsignedInteger('area_id');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->decimal('reference_price', 15, 0)->nullable();
            $table->decimal('expected_quantity_kg', 12, 3);
            $table->decimal('available_quantity_kg', 12, 3);
            $table->date('expected_harvest_date')->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('rejected_reason', 500)->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'species_id', 'size_grade_id', 'area_id'], 'idx_listing_search');
            $table->index(['status', 'available_quantity_kg'], 'idx_listing_qty');
            $table->index(['farm_id', 'status'], 'idx_listing_farm');

            $table->foreign('farm_id', 'fk_listing_farm')
                ->references('id')
                ->on('farms');
            $table->foreign('raft_id', 'fk_listing_raft')
                ->references('id')
                ->on('rafts');
            $table->foreign('species_id', 'fk_listing_species')
                ->references('id')
                ->on('lobster_species');
            $table->foreign('size_grade_id', 'fk_listing_size')
                ->references('id')
                ->on('size_grades');
            $table->foreign('area_id', 'fk_listing_area')
                ->references('id')
                ->on('areas');
        });

        DB::statement(
            'ALTER TABLE supply_listings ADD FULLTEXT INDEX ft_listing_text (title, description) WITH PARSER ngram'
        );
        DB::statement(
            "ALTER TABLE supply_listings ADD CONSTRAINT ck_listing_status CHECK (status IN ('draft','pending_review','open','sold_out','closed','rejected','hidden'))"
        );
        DB::statement(
            'ALTER TABLE supply_listings ADD CONSTRAINT ck_listing_qty CHECK (expected_quantity_kg > 0 AND available_quantity_kg >= 0)'
        );
        DB::statement(
            'ALTER TABLE supply_listings ADD CONSTRAINT ck_listing_price CHECK (reference_price IS NULL OR reference_price >= 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_listings');
    }
};
