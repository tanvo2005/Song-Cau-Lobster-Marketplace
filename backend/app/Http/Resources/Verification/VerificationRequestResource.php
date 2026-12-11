<?php

declare(strict_types=1);

namespace App\Http\Resources\Verification;

use App\Models\VerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VerificationRequest
 */
final class VerificationRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var VerificationRequest $verificationRequest */
        $verificationRequest = $this->resource;

        return [
            'id' => $verificationRequest->id,
            'farm_id' => $verificationRequest->farm_id,
            'status' => $verificationRequest->status->value,
            'submitted_at' => $verificationRequest->submitted_at,
            'reviewed_at' => $verificationRequest->reviewed_at,
            'review_note' => $verificationRequest->review_note,
            'documents' => VerificationDocumentResource::collection($verificationRequest->documents)->resolve($request),
            'created_at' => $verificationRequest->created_at,
            'updated_at' => $verificationRequest->updated_at,
        ];
    }
}
