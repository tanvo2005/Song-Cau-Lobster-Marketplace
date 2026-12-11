<?php

declare(strict_types=1);

namespace App\Data\Verification;

use App\Enums\VerificationRequestStatus;

final readonly class ListAdminVerificationFilterData
{
    public function __construct(
        public ?VerificationRequestStatus $status,
        public int $perPage,
    ) {}
}
