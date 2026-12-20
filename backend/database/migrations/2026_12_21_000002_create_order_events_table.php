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
        Schema::create('order_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('dimension', 12);
            $table->string('event_type', 40);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->json('payload')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['order_id', 'created_at'], 'idx_oevt_order');
            $table->foreign('order_id', 'fk_oevt_order')->references('id')->on('orders');
            $table->foreign('actor_user_id', 'fk_oevt_actor')->references('id')->on('users');
        });

        DB::statement(
            "ALTER TABLE order_events ADD CONSTRAINT ck_oevt_dim CHECK (dimension IN ('order','payment','settlement'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
    }
};
