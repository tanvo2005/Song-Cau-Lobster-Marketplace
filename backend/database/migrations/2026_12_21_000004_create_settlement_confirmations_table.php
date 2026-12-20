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
        Schema::create('settlement_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('settlement_id');
            $table->unsignedSmallInteger('revision_no');
            $table->string('party', 10);
            $table->unsignedBigInteger('user_id');
            $table->string('decision', 10);
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['settlement_id', 'revision_no', 'party'], 'uq_sconf');
            $table->foreign('settlement_id', 'fk_sconf_settle')->references('id')->on('order_settlements');
            $table->foreign('user_id', 'fk_sconf_user')->references('id')->on('users');
        });

        DB::statement("ALTER TABLE settlement_confirmations ADD CONSTRAINT ck_sconf_party CHECK (party IN ('buyer','seller'))");
        DB::statement("ALTER TABLE settlement_confirmations ADD CONSTRAINT ck_sconf_decision CHECK (decision IN ('confirmed','disputed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_confirmations');
    }
};
