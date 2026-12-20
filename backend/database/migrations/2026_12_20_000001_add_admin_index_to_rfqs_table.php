<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bổ sung chỉ mục toàn bảng (status, created_at) cho API Admin giám sát RFQ (S4-A1, ADR-0006 §19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rfqs', function (Blueprint $table): void {
            $table->index(['status', 'created_at'], 'idx_rfq_admin');
        });
    }

    public function down(): void
    {
        Schema::table('rfqs', function (Blueprint $table): void {
            $table->dropIndex('idx_rfq_admin');
        });
    }
};
