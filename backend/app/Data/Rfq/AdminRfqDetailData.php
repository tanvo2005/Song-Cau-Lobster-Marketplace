<?php

declare(strict_types=1);

namespace App\Data\Rfq;

use App\Models\Rfq;

final readonly class AdminRfqDetailData
{
    /**
     * @param  list<array{event: string, occurred_at: string|null, actor_side: string|null, summary: string}>  $timeline
     */
    public function __construct(
        public Rfq $rfq,
        public array $timeline,
    ) {}
}
