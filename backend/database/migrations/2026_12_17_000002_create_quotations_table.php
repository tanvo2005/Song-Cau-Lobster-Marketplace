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
        Schema::create('quotations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('rfq_id');
            $table->unsignedSmallInteger('version_no');
            $table->unsignedBigInteger('proposed_by');
            $table->string('proposer_side', 10);
            $table->decimal('unit_price', 15, 0);
            $table->decimal('quantity_kg', 12, 3);
            $table->string('delivery_terms', 500)->nullable();
            $table->string('payment_terms', 500)->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('note', 1000)->nullable();
            $table->dateTime('valid_until')->nullable();
            $table->string('status', 15)->default('sent');
            // Khóa phòng thủ tối đa 1 báo giá accepted cho mỗi RFQ; khớp App\Enums\QuotationStatus::Accepted
            // và quyết định Q-S4-10 trong docs/adr/0006-rfq-negotiation-and-agreement-rules.md.
            $table->unsignedBigInteger('accepted_rfq_id')
                ->nullable()
                ->storedAs("IF(status = 'accepted', rfq_id, NULL)");
            $table->unsignedBigInteger('responded_by')->nullable();
            $table->dateTime('responded_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['rfq_id', 'version_no'], 'uq_quote_version');
            $table->unique('accepted_rfq_id', 'uq_quote_one_accepted');
            $table->index(['rfq_id', 'status'], 'idx_quote_status');

            $table->foreign('rfq_id', 'fk_quote_rfq')
                ->references('id')
                ->on('rfqs');
            $table->foreign('proposed_by', 'fk_quote_proposer')
                ->references('id')
                ->on('users');
            $table->foreign('responded_by', 'fk_quote_responder')
                ->references('id')
                ->on('users');
        });

        DB::statement(
            "ALTER TABLE quotations ADD CONSTRAINT ck_quote_side CHECK (proposer_side IN ('seller','buyer'))"
        );
        DB::statement(
            "ALTER TABLE quotations ADD CONSTRAINT ck_quote_status CHECK (status IN ('sent','countered','accepted','rejected','expired','withdrawn'))"
        );
        DB::statement(
            'ALTER TABLE quotations ADD CONSTRAINT ck_quote_vals CHECK (unit_price > 0 AND quantity_kg > 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
