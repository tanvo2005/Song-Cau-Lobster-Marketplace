<?php

declare(strict_types=1);

namespace App\Data\Raft;

use App\Enums\RaftStatus;

final readonly class ListRaftsFilterData
{
    public function __construct(
        public ?RaftStatus $status,
        public ?int $areaId,
        public int $perPage,
    ) {}
}
