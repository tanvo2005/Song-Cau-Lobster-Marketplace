<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Rfq\RfqExpirationService;
use Illuminate\Console\Command;

final class ExpireStaleRfqsCommand extends Command
{
    protected $signature = 'rfq:expire-stale
        {--trigger=command : Nguồn kích hoạt nội bộ (command|schedule)}';

    protected $description = 'Quét và đánh dấu hết hạn các yêu cầu báo giá và báo giá quá hạn theo từng RFQ';

    public function handle(RfqExpirationService $expirationService): int
    {
        $rawTrigger = $this->option('trigger');
        $trigger = is_string($rawTrigger) && $rawTrigger === RfqExpirationService::TRIGGER_SCHEDULE
            ? RfqExpirationService::TRIGGER_SCHEDULE
            : RfqExpirationService::TRIGGER_COMMAND;

        $result = $expirationService->expireStale($trigger);

        $this->info(sprintf(
            'rfq:expire-stale [%s]: expired_rfqs=%d, expired_quotations=%d, skipped=%d, failed=%d',
            $trigger,
            $result->expiredRfqs,
            $result->expiredQuotations,
            $result->skipped,
            $result->failed,
        ));

        return $result->failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
