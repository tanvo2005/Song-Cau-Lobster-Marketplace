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
        Schema::create('rafts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('farm_id');
            $table->string('code', 30);
            $table->string('name', 120)->nullable();
            $table->unsignedInteger('area_id');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('location_visibility', 15)->default('area_only');
            $table->string('status', 15)->default('active');
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['farm_id', 'code'], 'uq_rafts_farm_code');
            $table->index('area_id', 'idx_rafts_area');

            $table->foreign('farm_id', 'fk_rafts_farm')
                ->references('id')
                ->on('farms');
            $table->foreign('area_id', 'fk_rafts_area')
                ->references('id')
                ->on('areas');
        });

        DB::statement(
            "ALTER TABLE rafts ADD CONSTRAINT ck_rafts_vis CHECK (location_visibility IN ('area_only','exact'))"
        );
        DB::statement(
            "ALTER TABLE rafts ADD CONSTRAINT ck_rafts_status CHECK (status IN ('active','inactive'))"
        );
        DB::statement(
            "ALTER TABLE rafts ADD CONSTRAINT ck_rafts_exact CHECK (location_visibility = 'area_only' OR (latitude IS NOT NULL AND longitude IS NOT NULL))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('rafts');
    }
};
