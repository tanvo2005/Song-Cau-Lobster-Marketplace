<?php

declare(strict_types=1);

namespace App\Data\Rfq;

use App\Enums\RfqStatus;

final readonly class ListRfqsFilterData
{
    /**
     * @param  list<RfqStatus>  $statuses
     */
    public function __construct(
        public array $statuses,
        public ?int $listingId,
        public int $perPage,
    ) {}
}
