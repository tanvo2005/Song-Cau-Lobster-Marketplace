<?php

declare(strict_types=1);

namespace App\Data\Catalog;

use App\Enums\AreaLevel;

final readonly class AreaFilterData
{
    public function __construct(
        public ?AreaLevel $level,
        public ?int $parentId,
        public int $perPage,
    ) {}
}
