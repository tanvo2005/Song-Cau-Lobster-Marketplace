<?php

declare(strict_types=1);

namespace App\Data\Farm;

final readonly class CreateFarmData
{
    public function __construct(
        public string $name,
        public string $representativeName,
        public string $phone,
        public string $address,
        public int $areaId,
        public ?string $description,
    ) {}
}
