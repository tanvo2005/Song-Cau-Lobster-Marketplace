<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_images', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('listing_id');
            $table->string('url', 500);
            $table->string('cloudinary_public_id', 255)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_cover')->default(false);
            $table->timestamp('created_at')->nullable();

            $table->index(['listing_id', 'sort_order'], 'idx_simg_listing');

            $table->foreign('listing_id', 'fk_simg_listing')
                ->references('id')
                ->on('supply_listings')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_images');
    }
};
