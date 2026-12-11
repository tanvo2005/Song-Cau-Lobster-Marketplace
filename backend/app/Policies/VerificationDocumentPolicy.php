<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\User;
use App\Models\VerificationDocument;

final class VerificationDocumentPolicy
{
    public function download(User $user, VerificationDocument $document): bool
    {
        if ($user->hasRole(RoleCode::Admin)) {
            return true;
        }

        if (! $user->hasRole(RoleCode::Farmer)) {
            return false;
        }

        return $document->request?->farm?->owner_user_id === $user->id;
    }
}
