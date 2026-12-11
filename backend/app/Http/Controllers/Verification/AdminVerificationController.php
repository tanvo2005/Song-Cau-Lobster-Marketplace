<?php

declare(strict_types=1);

namespace App\Http\Controllers\Verification;

use App\Http\Requests\Verification\ApproveVerificationRequest;
use App\Http\Requests\Verification\ListAdminVerificationRequestsRequest;
use App\Http\Requests\Verification\RejectVerificationRequest;
use App\Http\Resources\Verification\AdminVerificationRequestResource;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Services\Verification\VerificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

final class AdminVerificationController
{
    public function index(
        ListAdminVerificationRequestsRequest $request,
        VerificationService $verificationService,
    ): AnonymousResourceCollection {
        return AdminVerificationRequestResource::collection(
            $verificationService->listForAdmin($request->toFilter())
        );
    }

    public function show(
        VerificationRequest $verificationRequest,
        VerificationService $verificationService,
    ): AdminVerificationRequestResource {
        return new AdminVerificationRequestResource(
            $verificationService->getForAdmin($verificationRequest)
        );
    }

    public function approve(
        ApproveVerificationRequest $request,
        VerificationRequest $verificationRequest,
        VerificationService $verificationService,
    ): AdminVerificationRequestResource {
        $admin = $this->authenticatedUser($request);
        $approved = $verificationService->approveRequest($admin, $verificationRequest, $request->toData());

        return (new AdminVerificationRequestResource($approved))
            ->additional(['message' => __('verification.approved')]);
    }

    public function reject(
        RejectVerificationRequest $request,
        VerificationRequest $verificationRequest,
        VerificationService $verificationService,
    ): AdminVerificationRequestResource {
        $admin = $this->authenticatedUser($request);
        $rejected = $verificationService->rejectRequest($admin, $verificationRequest, $request->toData());

        return (new AdminVerificationRequestResource($rejected))
            ->additional(['message' => __('verification.rejected')]);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
