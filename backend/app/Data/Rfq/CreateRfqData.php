<?php

declare(strict_types=1);

namespace App\Data\Rfq;

final readonly class CreateRfqData
{
    public function __construct(
        public int $listingId,
        public string $requestedQuantityKg,
        public ?int $sizeGradeId,
        public ?int $targetUnitPrice,
        public ?string $neededByDate,
        public ?string $note,
    ) {}
}
