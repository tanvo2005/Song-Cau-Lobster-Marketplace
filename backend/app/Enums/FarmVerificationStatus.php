<?php

declare(strict_types=1);

namespace App\Enums;

enum FarmVerificationStatus: string
{
    case Unsubmitted = 'unsubmitted';
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
}
