<?php

declare(strict_types=1);

namespace App\Data\Verification;

use App\Models\Farm;
use App\Models\VerificationRequest;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class VerificationOverviewData
{
    /**
     * @param  LengthAwarePaginator<int, VerificationRequest>  $history
     */
    public function __construct(
        public Farm $farm,
        public ?VerificationRequest $latestRequest,
        public LengthAwarePaginator $history,
    ) {}
}
