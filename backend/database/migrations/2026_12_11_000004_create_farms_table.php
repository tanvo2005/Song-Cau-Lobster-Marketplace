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
        Schema::create('farms', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('owner_user_id');
            $table->string('name', 160);
            $table->string('representative_name', 120);
            $table->string('phone', 20);
            $table->string('address', 255);
            $table->unsignedInteger('area_id');
            $table->text('description')->nullable();
            $table->string('verification_status', 20)->default('unsubmitted');
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('owner_user_id', 'uq_farms_owner');
            $table->index('area_id', 'idx_farms_area');
            $table->index('verification_status', 'idx_farms_verif');

            $table->foreign('owner_user_id', 'fk_farms_owner')
                ->references('id')
                ->on('users');
            $table->foreign('area_id', 'fk_farms_area')
                ->references('id')
                ->on('areas');
        });

        DB::statement(
            "ALTER TABLE farms ADD CONSTRAINT ck_farms_verif CHECK (verification_status IN ('unsubmitted','pending','verified','rejected'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('farms');
    }
};
