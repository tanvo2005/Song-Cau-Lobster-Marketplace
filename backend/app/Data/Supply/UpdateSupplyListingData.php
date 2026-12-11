<?php

declare(strict_types=1);

namespace App\Data\Supply;

final readonly class UpdateSupplyListingData
{
    /**
     * @param  array<string, mixed>  $fields
     */
    public function __construct(
        public array $fields,
    ) {}
}
