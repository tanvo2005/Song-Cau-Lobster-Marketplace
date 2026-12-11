<?php

declare(strict_types=1);

namespace App\Http\Resources\Verification;

use App\Models\VerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VerificationRequest
 */
final class AdminVerificationRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var VerificationRequest $verificationRequest */
        $verificationRequest = $this->resource;
        $farm = $verificationRequest->farm;
        $area = $farm?->area;
        $reviewer = $verificationRequest->reviewer;

        return [
            'id' => $verificationRequest->id,
            'farm_id' => $verificationRequest->farm_id,
            'status' => $verificationRequest->status->value,
            'submitted_at' => $verificationRequest->submitted_at,
            'reviewed_at' => $verificationRequest->reviewed_at,
            'review_note' => $verificationRequest->review_note,
            'farm' => $farm === null ? null : [
                'id' => $farm->id,
                'name' => $farm->name,
                'representative_name' => $farm->representative_name,
                'phone' => $farm->phone,
                'address' => $farm->address,
                'area_id' => $farm->area_id,
                'area' => $area === null ? null : [
                    'id' => $area->id,
                    'code' => $area->code,
                    'name' => $area->name,
                    'level' => $area->level->value,
                ],
                'verification_status' => $farm->verification_status->value,
                'verified_at' => $farm->verified_at,
            ],
            'reviewer' => $reviewer === null ? null : [
                'id' => $reviewer->id,
                'full_name' => $reviewer->full_name,
                'email' => $reviewer->email,
            ],
            'documents' => VerificationDocumentResource::collection($verificationRequest->documents)->resolve($request),
            'created_at' => $verificationRequest->created_at,
            'updated_at' => $verificationRequest->updated_at,
        ];
    }
}
