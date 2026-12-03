<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->tinyIncrements('id');
            $table->string('code', 20)->unique();   // FARMER | TRADER | CUSTOMER | ADMIN
            $table->string('name', 60);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
