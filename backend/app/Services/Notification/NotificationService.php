<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class NotificationService
{
    /**
     * Gửi thông báo trong ứng dụng sau commit giao dịch (side-effect an toàn, không làm hỏng nghiệp vụ chính).
     *
     * @param  array<string, mixed>  $meta
     */
    public static function sendAfterCommit(
        int $userId,
        string $type,
        string $title,
        string $body,
        ?string $actionUrl = null,
        array $meta = [],
    ): void {
        try {
            UserNotification::query()->create([
                'id' => (string) Str::uuid(),
                'type' => $type,
                'notifiable_type' => User::class,
                'notifiable_id' => $userId,
                'data' => [
                    'title' => $title,
                    'body' => $body,
                    'action_url' => $actionUrl,
                    'meta' => $meta,
                ],
                'read_at' => null,
            ]);
        } catch (Throwable $e) {
            Log::warning('notification.dispatch_failed', [
                'type' => $type,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return LengthAwarePaginator<int, UserNotification>
     */
    public function listForUser(User $user, bool $unreadOnly = false, int $perPage = 20): LengthAwarePaginator
    {
        $query = UserNotification::query()
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id);

        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        return $query
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    public function unreadCount(User $user): int
    {
        return UserNotification::query()
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->count();
    }

    public function markRead(User $user, string $notificationId): UserNotification
    {
        $notification = UserNotification::query()
            ->where('id', $notificationId)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->first();

        if (! $notification instanceof UserNotification) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        if ($notification->read_at === null) {
            $notification->read_at = Carbon::now();
            $notification->save();
        }

        return $notification;
    }

    public function markAllRead(User $user): int
    {
        return UserNotification::query()
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => Carbon::now()]);
    }
}
