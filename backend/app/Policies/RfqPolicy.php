<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\User;

final class RfqPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive()
            && $user->hasRole(RoleCode::Trader, RoleCode::Farmer);
    }
}
