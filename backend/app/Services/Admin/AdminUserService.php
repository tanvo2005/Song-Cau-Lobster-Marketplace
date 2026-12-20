<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Data\Audit\AuditLogEntry;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\UserStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\TransactionRunner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

final class AdminUserService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    /**
     * @param  array{q: ?string, role: ?string, status: ?string, per_page: int}  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function listUsers(array $filters): LengthAwarePaginator
    {
        $query = User::query()
            ->with(['role:id,code,name', 'farm:id,owner_user_id,name,verification_status', 'traderProfile:user_id,business_name']);

        if ($filters['role'] !== null) {
            $roleCode = $filters['role'];
            $query->whereHas('role', static function (Builder $builder) use ($roleCode): void {
                $builder->where('code', $roleCode);
            });
        }

        if ($filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }

        if ($filters['q'] !== null) {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']);
            $pattern = '%'.$escaped.'%';
            $query->where(static function (Builder $sub) use ($pattern): void {
                $sub->whereRaw("full_name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page']);
    }

    public function findUserOrFail(string $rawUserId): User
    {
        $userId = $this->parsePositiveIdOrFail($rawUserId);
        $user = User::query()
            ->with(['role:id,code,name', 'farm:id,owner_user_id,name,verification_status', 'traderProfile:user_id,business_name'])
            ->whereKey($userId)
            ->first();

        if (! $user instanceof User) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return $user;
    }

    public function lockUser(User $admin, string $rawUserId, string $reason, ?string $ipAddress = null): User
    {
        $targetId = $this->parsePositiveIdOrFail($rawUserId);

        if ($targetId === $admin->id) {
            throw new BusinessConflictException((string) __('admin.cannot_lock_self'));
        }

        /** @var User $locked */
        $locked = $this->transactionRunner->run(function () use ($admin, $targetId, $reason, $ipAddress): User {
            $target = User::query()->whereKey($targetId)->lockForUpdate()->first();
            if (! $target instanceof User) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            if ($target->status === UserStatus::Locked) {
                throw new BusinessConflictException((string) __('admin.user_already_locked'));
            }

            $oldStatus = $target->status->value;
            $target->status = UserStatus::Locked;
            $target->locked_at = Carbon::now();
            $target->locked_by = $admin->id;
            $target->locked_reason = $reason;
            $target->save();

            // Thu hồi toàn bộ Sanctum tokens (FR06, AC16)
            $revokedCount = $target->tokens()->delete();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::UserLock,
                entityType: AuditEntityType::User,
                entityId: $target->id,
                actorUserId: $admin->id,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => UserStatus::Locked->value, 'revoked_tokens' => $revokedCount],
                ipAddress: $ipAddress,
            ));

            return $target;
        }, 'admin.user.lock');

        return $locked->load(['role:id,code,name', 'farm:id,owner_user_id,name,verification_status', 'traderProfile:user_id,business_name']);
    }

    public function unlockUser(User $admin, string $rawUserId, ?string $ipAddress = null): User
    {
        $targetId = $this->parsePositiveIdOrFail($rawUserId);

        /** @var User $unlocked */
        $unlocked = $this->transactionRunner->run(function () use ($admin, $targetId, $ipAddress): User {
            $target = User::query()->whereKey($targetId)->lockForUpdate()->first();
            if (! $target instanceof User) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            if ($target->status !== UserStatus::Locked) {
                throw new BusinessConflictException((string) __('admin.user_not_locked'));
            }

            $target->status = UserStatus::Active;
            $target->locked_at = null;
            $target->locked_by = null;
            $target->locked_reason = null;
            $target->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::UserUnlock,
                entityType: AuditEntityType::User,
                entityId: $target->id,
                actorUserId: $admin->id,
                oldValues: ['status' => UserStatus::Locked->value],
                newValues: ['status' => UserStatus::Active->value],
                ipAddress: $ipAddress,
            ));

            return $target;
        }, 'admin.user.unlock');

        return $unlocked->load(['role:id,code,name', 'farm:id,owner_user_id,name,verification_status', 'traderProfile:user_id,business_name']);
    }

    private function parsePositiveIdOrFail(string $raw): int
    {
        if (preg_match('/^[1-9]\d*$/', $raw) !== 1) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }
        $val = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($val === false) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return (int) $val;
    }
}
