<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rfqs', function (Blueprint $table): void {
            // ADR-0006 (Q-S4-9, Q-S4-15): lưu thông tin kết thúc khi RFQ bị rejected/cancelled/expired
            // (expired do hệ thống đặt closed_by = NULL ở S4-05b; không đặt khi accepted).
            $table->unsignedBigInteger('closed_by')->nullable()->after('sent_at');
            $table->string('close_reason', 500)->nullable()->after('closed_by');
            $table->dateTime('closed_at')->nullable()->after('close_reason');

            $table->foreign('closed_by', 'fk_rfq_closer')
                ->references('id')
                ->on('users');
        });

        Schema::table('quotations', function (Blueprint $table): void {
            // ADR-0006 (Q-S4-9): ghi đúng một lần khi phiên bản chuyển sent -> rejected.
            $table->string('reject_reason', 500)->nullable()->after('responded_at');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            $table->dropColumn('reject_reason');
        });

        Schema::table('rfqs', function (Blueprint $table): void {
            $table->dropForeign('fk_rfq_closer');
            $table->dropColumn(['closed_by', 'close_reason', 'closed_at']);
        });
    }
};
