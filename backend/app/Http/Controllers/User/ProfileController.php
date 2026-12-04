<?php

declare(strict_types=1);

namespace App\Http\Controllers\User;

use App\Http\Requests\User\UpdateProfileRequest;
use App\Http\Resources\User\ProfileResource;
use App\Models\User;
use App\Services\User\ProfileService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ProfileController
{
    public function show(Request $request, ProfileService $profileService): ProfileResource
    {
        return new ProfileResource(
            $profileService->getProfile($this->authenticatedUser($request))
        );
    }

    public function update(
        UpdateProfileRequest $request,
        ProfileService $profileService,
    ): ProfileResource {
        $user = $profileService->updateProfile(
            $this->authenticatedUser($request),
            $request->toData(),
        );

        return new ProfileResource($user, __('user.profile_updated'));
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
