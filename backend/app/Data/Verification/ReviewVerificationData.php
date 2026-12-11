<?php

declare(strict_types=1);

namespace App\Data\Verification;

final readonly class ReviewVerificationData
{
    public function __construct(
        public ?string $reviewNote,
        public ?string $ipAddress,
    ) {}
}
