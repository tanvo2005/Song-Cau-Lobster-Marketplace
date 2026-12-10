<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lobster_species', function (Blueprint $table): void {
            $table->smallIncrements('id');
            $table->string('code', 30)->unique('uq_species_code');
            $table->string('name', 100);
            $table->string('scientific_name', 150)->nullable();
            $table->string('description', 500)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lobster_species');
    }
};
