<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->string('doc_type', 30);
            $table->string('storage_disk', 20)->default('private');
            $table->string('storage_path', 500);
            $table->string('original_name', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('request_id', 'idx_vdoc_request');

            $table->foreign('request_id', 'fk_vdoc_request')
                ->references('id')
                ->on('verification_requests');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_documents');
    }
};
