<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Data\User\UpdateProfileData;
use App\Enums\RoleCode;
use App\Models\TraderProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ProfileService
{
    public function getProfile(User $user): User
    {
        return $user->load(['role', 'traderProfile']);
    }

    public function updateProfile(User $user, UpdateProfileData $profileData): User
    {
        return DB::transaction(function () use ($user, $profileData): User {
            $user->fill($profileData->userFields);

            if ($user->isDirty()) {
                $user->save();
            }

            if ($user->hasRole(RoleCode::Trader)) {
                TraderProfile::query()->updateOrCreate(
                    ['user_id' => $user->getKey()],
                    $profileData->traderProfileFields,
                );
            }

            return User::query()
                ->with(['role', 'traderProfile'])
                ->findOrFail($user->getKey());
        });
    }
}
