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
        Schema::create('size_grades', function (Blueprint $table): void {
            $table->smallIncrements('id');
            $table->string('code', 30)->unique('uq_size_code');
            $table->string('name', 100);
            $table->unsignedInteger('min_weight_g')->nullable();
            $table->unsignedInteger('max_weight_g')->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });

        DB::statement(
            'ALTER TABLE size_grades ADD CONSTRAINT ck_size_range CHECK (max_weight_g IS NULL OR min_weight_g IS NULL OR max_weight_g >= min_weight_g)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('size_grades');
    }
};
