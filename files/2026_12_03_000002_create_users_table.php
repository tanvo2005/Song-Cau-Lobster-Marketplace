<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('role_id');
            $table->string('full_name', 120);
            $table->string('email', 190)->unique();          // đăng nhập bằng email
            $table->string('phone', 20);                     // liên hệ giao dịch, không dùng để đăng nhập
            $table->string('password');
            $table->string('status', 20)->default('active'); // active | pending | locked (FR06)
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->unsignedBigInteger('locked_by')->nullable();
            $table->string('locked_reason')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index('phone');
            $table->index(['role_id', 'status']);
            $table->foreign('role_id')->references('id')->on('roles');
            $table->foreign('locked_by')->references('id')->on('users');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT ck_users_status CHECK (status IN ('pending','active','locked'))");

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
