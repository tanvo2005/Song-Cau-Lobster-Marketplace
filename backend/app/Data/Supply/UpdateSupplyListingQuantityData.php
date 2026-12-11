<?php

declare(strict_types=1);

namespace App\Data\Supply;

final readonly class UpdateSupplyListingQuantityData
{
    public function __construct(
        public ?string $expectedQuantityKg,
        public ?string $availableQuantityKg,
    ) {}
}
