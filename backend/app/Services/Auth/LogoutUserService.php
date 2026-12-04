<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Laravel\Sanctum\PersonalAccessToken;

final class LogoutUserService
{
    public function logout(PersonalAccessToken $token): void
    {
        $token->delete();
    }
}
