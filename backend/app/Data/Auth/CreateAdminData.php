<?php

declare(strict_types=1);

namespace App\Data\Auth;

final readonly class CreateAdminData
{
    public function __construct(
        public string $fullName,
        public string $email,
        public string $phone,
        public string $password,
    ) {}
}
