<?php

declare(strict_types=1);

namespace App\Data\Rfq;

use App\Enums\RfqStatus;

final readonly class ListAdminRfqsFilterData
{
    /**
     * @param  list<RfqStatus>  $statuses
     */
    public function __construct(
        public array $statuses,
        public ?string $code,
        public ?string $dateFrom,
        public ?string $dateTo,
        public int $perPage,
    ) {}
}
