<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Data\Auth\AuthenticatedUserResult;
use App\Data\Auth\RegisterUserData;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\TraderProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RegisterUserService
{
    public function __construct(
        private readonly IssueTokenService $issueTokenService,
    ) {}

    public function register(RegisterUserData $registerUserData): AuthenticatedUserResult
    {
        return DB::transaction(function () use ($registerUserData): AuthenticatedUserResult {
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

            return new AuthenticatedUserResult(
                user: $user->load('role'),
                plainTextToken: $this->issueTokenService->issue($user),
            );
        });
    }
}
