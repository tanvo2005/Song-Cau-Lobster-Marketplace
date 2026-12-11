<?php

declare(strict_types=1);

namespace App\Data\Raft;

final readonly class UpdateRaftData
{
    /**
     * @param  array<string, mixed>  $fields
     */
    public function __construct(
        public array $fields,
    ) {}
}
