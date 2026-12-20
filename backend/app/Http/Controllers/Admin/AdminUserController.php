<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminUsersRequest;
use App\Http\Requests\Admin\LockUserRequest;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\User;
use App\Services\Admin\AdminUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AdminUserController extends Controller
{
    public function __construct(
        private readonly AdminUserService $adminUserService,
    ) {}

    public function index(ListAdminUsersRequest $request): JsonResponse
    {
        $paginator = $this->adminUserService->listUsers($request->filters());

        return response()->json([
            'data' => AdminUserResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, string $user): JsonResponse
    {
        $found = $this->adminUserService->findUserOrFail($user);

        return response()->json([
            'data' => (new AdminUserResource($found))->resolve($request),
        ]);
    }

    public function lock(LockUserRequest $request, string $user): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $locked = $this->adminUserService->lockUser($admin, $user, $request->reason(), $request->ip());

        return response()->json([
            'message' => (string) __('admin.user_locked'),
            'data' => (new AdminUserResource($locked))->resolve($request),
        ]);
    }

    public function unlock(Request $request, string $user): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $unlocked = $this->adminUserService->unlockUser($admin, $user, $request->ip());

        return response()->json([
            'message' => (string) __('admin.user_unlocked'),
            'data' => (new AdminUserResource($unlocked))->resolve($request),
        ]);
    }
}
