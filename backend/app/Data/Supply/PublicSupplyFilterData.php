<?php

declare(strict_types=1);

namespace App\Data\Supply;

use App\Enums\PublicSupplySort;

final readonly class PublicSupplyFilterData
{
    public function __construct(
        public ?string $keyword,
        public ?int $speciesId,
        public ?int $sizeGradeId,
        public ?int $areaId,
        public ?string $minQty,
        public ?string $maxQty,
        public PublicSupplySort $sort,
        public int $perPage,
    ) {}
}
