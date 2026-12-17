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
            // Danh sách trạng thái đang hoạt động phải luôn khớp App\Enums\RfqStatus::activeValues()
            // và quyết định Q-S4-1 / Q-S4-10 trong docs/adr/0006-rfq-negotiation-and-agreement-rules.md.
            $table->string('active_buyer_listing_key', 45)
                ->nullable()
                ->storedAs("IF(status IN ('sent','responding','quoted'), CONCAT(buyer_id, ':', listing_id), NULL)")
                ->after('status');

            $table->unique('active_buyer_listing_key', 'uq_rfq_active_buyer_listing');
        });
    }

    public function down(): void
    {
        Schema::table('rfqs', function (Blueprint $table): void {
            $table->dropUnique('uq_rfq_active_buyer_listing');
            $table->dropColumn('active_buyer_listing_key');
        });
    }
};
