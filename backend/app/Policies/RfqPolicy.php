<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\Farm;
use App\Models\Rfq;
use App\Models\User;

final class RfqPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive()
            && $user->hasRole(RoleCode::Trader, RoleCode::Farmer);
    }

    public function view(User $user, Rfq $rfq): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        if ($user->hasRole(RoleCode::Trader)) {
            return $rfq->buyer_id === $user->id;
        }

        if ($user->hasRole(RoleCode::Farmer)) {
            $farmId = Farm::withTrashed()
                ->where('owner_user_id', $user->id)
                ->value('id');

            return $farmId !== null && $rfq->seller_farm_id === (int) $farmId;
        }

        return false;
    }
}
