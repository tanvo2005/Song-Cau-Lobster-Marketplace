<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('areas', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('parent_id')->nullable();
            $table->string('code', 30)->unique('uq_areas_code');
            $table->string('name', 120);
            $table->string('level', 20)->default('ward');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);

            $table->foreign('parent_id', 'fk_areas_parent')
                ->references('id')
                ->on('areas');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('areas');
    }
};
