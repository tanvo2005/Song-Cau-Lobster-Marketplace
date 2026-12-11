<?php

declare(strict_types=1);

namespace App\Http\Resources\Verification;

use App\Data\Verification\VerificationOverviewData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class VerificationOverviewResource extends JsonResource
{
    public function __construct(VerificationOverviewData $resource)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var VerificationOverviewData $overview */
        $overview = $this->resource;
        $history = $overview->history;

        return [
            'verification_status' => $overview->farm->verification_status->value,
            'verified_at' => $overview->farm->verified_at,
            'latest_request' => $overview->latestRequest === null
                ? null
                : VerificationRequestResource::make($overview->latestRequest)->resolve($request),
            'history' => [
                'data' => VerificationRequestResource::collection($history->items())->resolve($request),
                'meta' => [
                    'current_page' => $history->currentPage(),
                    'last_page' => $history->lastPage(),
                    'per_page' => $history->perPage(),
                    'total' => $history->total(),
                ],
            ],
        ];
    }
}
