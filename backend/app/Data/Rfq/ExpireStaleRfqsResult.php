<?php

declare(strict_types=1);

namespace App\Data\Rfq;

final readonly class ExpireStaleRfqsResult
{
    public function __construct(
        public int $expiredRfqs,
        public int $expiredQuotations,
        public int $skipped,
        public int $failed,
    ) {}
}
