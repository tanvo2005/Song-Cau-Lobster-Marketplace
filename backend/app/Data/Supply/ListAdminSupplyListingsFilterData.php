<?php

declare(strict_types=1);

namespace App\Data\Supply;

use App\Enums\SupplyListingStatus;

final readonly class ListAdminSupplyListingsFilterData
{
    public function __construct(
        public ?SupplyListingStatus $status,
        public ?int $farmId,
        public ?int $speciesId,
        public ?int $areaId,
        public int $perPage,
    ) {}
}
