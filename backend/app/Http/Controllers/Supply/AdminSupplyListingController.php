<?php

declare(strict_types=1);

namespace App\Http\Controllers\Supply;

use App\Http\Requests\Supply\ListAdminSupplyListingsRequest;
use App\Http\Requests\Supply\OptionalModerationReasonRequest;
use App\Http\Requests\Supply\RequiredModerationReasonRequest;
use App\Http\Resources\Supply\AdminSupplyListingResource;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Supply\AdminSupplyListingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

final class AdminSupplyListingController
{
    public function index(
        ListAdminSupplyListingsRequest $request,
        AdminSupplyListingService $adminService,
    ): AnonymousResourceCollection {
        return AdminSupplyListingResource::collection(
            $adminService->listForAdmin($request->toFilter())
        );
    }

    public function show(
        SupplyListing $listing,
        AdminSupplyListingService $adminService,
    ): AdminSupplyListingResource {
        return new AdminSupplyListingResource(
            $adminService->getForAdmin($listing)
        );
    }

    public function approve(
        OptionalModerationReasonRequest $request,
        SupplyListing $listing,
        AdminSupplyListingService $adminService,
    ): AdminSupplyListingResource {
        $admin = $this->authenticatedUser($request);
        $approved = $adminService->approveListing($admin, $listing, $request->toData());

        return (new AdminSupplyListingResource($approved))
            ->additional(['message' => __('supply.admin_approved')]);
    }

    public function reject(
        RequiredModerationReasonRequest $request,
        SupplyListing $listing,
        AdminSupplyListingService $adminService,
    ): AdminSupplyListingResource {
        $admin = $this->authenticatedUser($request);
        $rejected = $adminService->rejectListing($admin, $listing, $request->toData());

        return (new AdminSupplyListingResource($rejected))
            ->additional(['message' => __('supply.admin_rejected')]);
    }

    public function hide(
        RequiredModerationReasonRequest $request,
        SupplyListing $listing,
        AdminSupplyListingService $adminService,
    ): AdminSupplyListingResource {
        $admin = $this->authenticatedUser($request);
        $hidden = $adminService->hideListing($admin, $listing, $request->toData());

        return (new AdminSupplyListingResource($hidden))
            ->additional(['message' => __('supply.admin_hidden')]);
    }

    public function unhide(
        OptionalModerationReasonRequest $request,
        SupplyListing $listing,
        AdminSupplyListingService $adminService,
    ): AdminSupplyListingResource {
        $admin = $this->authenticatedUser($request);
        $unhidden = $adminService->unhideListing($admin, $listing, $request->toData());

        return (new AdminSupplyListingResource($unhidden))
            ->additional(['message' => __('supply.admin_unhidden')]);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
