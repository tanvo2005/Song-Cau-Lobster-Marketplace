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
        Schema::create('verification_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('farm_id');
            $table->string('status', 15)->default('pending');
            $table->dateTime('submitted_at');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->unsignedBigInteger('pending_farm_id')
                ->nullable()
                ->storedAs("IF(status = 'pending', farm_id, NULL)");
            $table->timestamps();

            $table->unique('pending_farm_id', 'uq_verif_one_pending');
            $table->index(['status', 'submitted_at'], 'idx_verif_queue');

            $table->foreign('farm_id', 'fk_verif_farm')
                ->references('id')
                ->on('farms');
            $table->foreign('reviewed_by', 'fk_verif_reviewer')
                ->references('id')
                ->on('users');
        });

        DB::statement(
            "ALTER TABLE verification_requests ADD CONSTRAINT ck_verif_status CHECK (status IN ('pending','approved','rejected'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_requests');
    }
};
