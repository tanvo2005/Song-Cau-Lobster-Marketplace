<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\Raft;
use App\Models\User;

final class RaftPolicy
{
    public function view(User $user, Raft $raft): bool
    {
        return $user->hasRole(RoleCode::Farmer)
            && $raft->farm?->owner_user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleCode::Farmer);
    }

    public function update(User $user, Raft $raft): bool
    {
        return $user->hasRole(RoleCode::Farmer)
            && $raft->farm?->owner_user_id === $user->id;
    }
}
