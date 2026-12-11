<?php

declare(strict_types=1);

namespace App\Data\Farm;

final readonly class UpdateFarmData
{
    /**
     * @param  array<string, mixed>  $fields
     */
    public function __construct(
        public array $fields,
        public ?int $actorUserId = null,
        public ?string $ipAddress = null,
    ) {}
}
