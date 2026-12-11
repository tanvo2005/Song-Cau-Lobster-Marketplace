<?php

declare(strict_types=1);

namespace App\Data\Supply;

final readonly class ModerateSupplyListingData
{
    public function __construct(
        public ?string $reason,
        public ?string $ipAddress,
    ) {}
}
