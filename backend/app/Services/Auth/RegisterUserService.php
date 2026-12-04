<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Data\Auth\RegisterUserData;
use App\Data\Auth\RegisterUserResult;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\TraderProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RegisterUserService
{
    private const TOKEN_NAME = 'auth';

    private const TOKEN_EXPIRATION_DAYS = 7;

    public function register(RegisterUserData $registerUserData): RegisterUserResult
    {
        return DB::transaction(function () use ($registerUserData): RegisterUserResult {
            $role = Role::query()
                ->where('code', $registerUserData->roleCode->value)
                ->firstOrFail();

            $user = new User([
                'full_name' => $registerUserData->fullName,
                'email' => $registerUserData->email,
                'phone' => $registerUserData->phone,
                'password' => $registerUserData->password,
            ]);
            $user->role_id = $role->id;
            $user->status = UserStatus::Active;
            $user->save();

            if ($registerUserData->roleCode === RoleCode::Trader) {
                TraderProfile::query()->create(['user_id' => $user->id]);
            }

            $plainTextToken = $user->createToken(
                self::TOKEN_NAME,
                ['*'],
                now()->addDays(self::TOKEN_EXPIRATION_DAYS)
            )->plainTextToken;

            return new RegisterUserResult(
                user: $user->load('role'),
                plainTextToken: $plainTextToken,
            );
        });
    }
}
