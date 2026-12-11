<?php

declare(strict_types=1);

namespace App\Data\Supply;

final readonly class CreateSupplyListingData
{
    public function __construct(
        public ?int $raftId,
        public int $speciesId,
        public int $sizeGradeId,
        public string $title,
        public ?string $description,
        public ?int $referencePrice,
        public string $expectedQuantityKg,
        public string $availableQuantityKg,
        public ?string $expectedHarvestDate,
    ) {}
}
