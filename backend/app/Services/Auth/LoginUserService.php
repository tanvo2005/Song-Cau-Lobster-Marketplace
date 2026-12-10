<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Data\Auth\AuthenticatedUserResult;
use App\Data\Auth\LoginUserData;
use App\Enums\UserStatus;
use App\Exceptions\Auth\AccountStatusException;
use App\Exceptions\Auth\InvalidCredentialsException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class LoginUserService
{
    private const DUMMY_PASSWORD_HASH = '$2y$12$0Fsh6AYIRssio/5rkSrjC.vmmOBBxHFv8Nizjq3jSAmNnpOerFIPK';

    public function __construct(
        private readonly IssueTokenService $issueTokenService,
    ) {}

    public function login(LoginUserData $loginUserData): AuthenticatedUserResult
    {
        $user = User::query()->where('email', $loginUserData->email)->first();
        $passwordHash = $user !== null ? $user->password : self::DUMMY_PASSWORD_HASH;
        $passwordIsValid = Hash::check($loginUserData->password, $passwordHash);

        if ($user === null || ! $passwordIsValid) {
            throw new InvalidCredentialsException;
        }

        if ($user->status !== UserStatus::Active) {
            throw new AccountStatusException($user->status);
        }

        return DB::transaction(function () use ($user): AuthenticatedUserResult {
            $user->last_login_at = now();
            $user->save();

            return new AuthenticatedUserResult(
                user: $user->load('role'),
                plainTextToken: $this->issueTokenService->issue($user),
            );
        });
    }
}
