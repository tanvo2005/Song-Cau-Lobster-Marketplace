<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\SupplyListing;
use App\Models\User;

final class SupplyListingPolicy
{
    public function view(User $user, SupplyListing $listing): bool
    {
        return $user->hasRole(RoleCode::Farmer)
            && $listing->farm?->owner_user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleCode::Farmer);
    }

    public function update(User $user, SupplyListing $listing): bool
    {
        return $user->hasRole(RoleCode::Farmer)
            && $listing->farm?->owner_user_id === $user->id;
    }

    public function delete(User $user, SupplyListing $listing): bool
    {
        return $user->hasRole(RoleCode::Farmer)
            && $listing->farm?->owner_user_id === $user->id;
    }
}
