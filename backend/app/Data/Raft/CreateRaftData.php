<?php

declare(strict_types=1);

namespace App\Data\Raft;

final readonly class CreateRaftData
{
    public function __construct(
        public string $code,
        public ?string $name,
        public int $areaId,
        public ?float $latitude,
        public ?float $longitude,
        public ?string $note,
    ) {}
}
