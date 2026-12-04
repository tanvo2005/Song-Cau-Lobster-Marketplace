<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

use App\Enums\UserStatus;
use RuntimeException;

final class AccountStatusException extends RuntimeException
{
    public function __construct(
        public readonly UserStatus $status,
    ) {
        parent::__construct();
    }
}
