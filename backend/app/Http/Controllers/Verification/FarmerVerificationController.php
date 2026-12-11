<?php

declare(strict_types=1);

namespace App\Http\Controllers\Verification;

use App\Http\Requests\Verification\ListVerificationHistoryRequest;
use App\Http\Requests\Verification\SubmitVerificationRequest;
use App\Http\Resources\Verification\VerificationOverviewResource;
use App\Http\Resources\Verification\VerificationRequestResource;
use App\Models\User;
use App\Services\Verification\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class FarmerVerificationController
{
    public function show(
        ListVerificationHistoryRequest $request,
        VerificationService $verificationService,
    ): VerificationOverviewResource {
        $user = $this->authenticatedUser($request);

        return new VerificationOverviewResource(
            $verificationService->getFarmerOverview($user, $request->perPage())
        );
    }

    public function store(
        SubmitVerificationRequest $request,
        VerificationService $verificationService,
    ): JsonResponse {
        $user = $this->authenticatedUser($request);
        $verificationRequest = $verificationService->submitVerification($user, $request->toData());

        return (new VerificationRequestResource($verificationRequest))
            ->additional(['message' => __('verification.submitted')])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
