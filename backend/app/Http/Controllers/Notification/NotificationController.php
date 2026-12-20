<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notification;

use App\Http\Controllers\Controller;
use App\Http\Resources\Notification\NotificationResource;
use App\Models\User;
use App\Services\Notification\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'unread' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $unreadOnly = (bool) ($validated['unread'] ?? false);
        $perPage = (int) ($validated['per_page'] ?? 20);

        $paginator = $this->notificationService->listForUser($user, $unreadOnly, $perPage);

        return response()->json([
            'data' => NotificationResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'unread_count' => $this->notificationService->unreadCount($user),
            ],
        ]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $this->notificationService->markRead($user, $notification);

        return response()->json([
            'message' => 'Đã đánh dấu đã đọc.',
            'data' => (new NotificationResource($updated))->resolve($request),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $count = $this->notificationService->markAllRead($user);

        return response()->json([
            'message' => 'Đã đánh dấu tất cả thông báo là đã đọc.',
            'data' => [
                'marked_count' => $count,
            ],
        ]);
    }
}
