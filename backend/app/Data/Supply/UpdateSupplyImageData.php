<?php

declare(strict_types=1);

namespace App\Data\Supply;

final readonly class UpdateSupplyImageData
{
    public function __construct(
        public ?bool $isCover,
        public ?int $sortOrder,
    ) {}
}
