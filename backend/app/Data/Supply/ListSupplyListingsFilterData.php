<?php

declare(strict_types=1);

namespace App\Data\Supply;

use App\Enums\SupplyListingStatus;

final readonly class ListSupplyListingsFilterData
{
    public function __construct(
        public ?SupplyListingStatus $status,
        public ?int $speciesId,
        public int $perPage,
    ) {}
}
