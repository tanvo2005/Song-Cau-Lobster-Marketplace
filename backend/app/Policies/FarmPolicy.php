<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\Farm;
use App\Models\User;

final class FarmPolicy
{
    public function view(User $user, Farm $farm): bool
    {
        return $user->hasRole(RoleCode::Farmer) && $farm->owner_user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleCode::Farmer);
    }

    public function update(User $user, Farm $farm): bool
    {
        return $user->hasRole(RoleCode::Farmer) && $farm->owner_user_id === $user->id;
    }
}
