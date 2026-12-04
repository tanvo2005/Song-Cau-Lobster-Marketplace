<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;

final class IssueTokenService
{
    private const TOKEN_NAME = 'auth';

    private const TOKEN_EXPIRATION_DAYS = 7;

    public function issue(User $user): string
    {
        return $user->createToken(
            self::TOKEN_NAME,
            ['*'],
            now()->addDays(self::TOKEN_EXPIRATION_DAYS)
        )->plainTextToken;
    }
}
