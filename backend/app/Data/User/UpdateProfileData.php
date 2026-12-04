<?php

declare(strict_types=1);

namespace App\Data\User;

final readonly class UpdateProfileData
{
    /**
     * @param  array{full_name?: string, phone?: string}  $userFields
     * @param  array{business_name?: string|null, address?: string|null, note?: string|null}  $traderProfileFields
     */
    public function __construct(
        public array $userFields,
        public array $traderProfileFields,
    ) {}
}
