<?php

declare(strict_types=1);

namespace App\Data\Auth;

use App\Enums\RoleCode;

final readonly class RegisterUserData
{
    public function __construct(
        public string $fullName,
        public string $email,
        public string $phone,
        public string $password,
        public RoleCode $roleCode,
    ) {}
}
