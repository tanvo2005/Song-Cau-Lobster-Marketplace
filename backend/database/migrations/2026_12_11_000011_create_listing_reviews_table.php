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
        Schema::create('listing_reviews', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('admin_id');
            $table->string('action', 15);
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['listing_id', 'created_at'], 'idx_lrev_listing');

            $table->foreign('listing_id', 'fk_lrev_listing')
                ->references('id')
                ->on('supply_listings');
            $table->foreign('admin_id', 'fk_lrev_admin')
                ->references('id')
                ->on('users');
        });

        DB::statement(
            "ALTER TABLE listing_reviews ADD CONSTRAINT ck_lrev_action CHECK (action IN ('approve','reject','hide','unhide'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_reviews');
    }
};
