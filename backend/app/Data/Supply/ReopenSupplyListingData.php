<?php

declare(strict_types=1);

namespace App\Data\Supply;

final readonly class ReopenSupplyListingData
{
    public function __construct(
        public ?string $availableQuantityKg,
    ) {}
}
