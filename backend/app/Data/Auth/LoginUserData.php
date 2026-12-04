<?php

declare(strict_types=1);

namespace App\Data\Auth;

final readonly class LoginUserData
{
    public function __construct(
        public string $email,
        public string $password,
    ) {}
}
