<?php

declare(strict_types=1);

namespace App\Services\Raft;

use App\Data\Audit\AuditLogEntry;
use App\Data\Raft\CreateRaftData;
use App\Data\Raft\ListRaftsFilterData;
use App\Data\Raft\UpdateRaftData;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\RaftLocationVisibility;
use App\Enums\RaftStatus;
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Models\Farm;
use App\Models\Raft;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\TransactionRunner;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class RaftService
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Raft>
     */
    public function listOwnedRafts(User $user, ListRaftsFilterData $filter): LengthAwarePaginator
    {
        $farm = $this->requireOwnedFarm($user);

        $query = Raft::query()
            ->with('area')
            ->where('farm_id', $farm->id);

        if ($filter->status !== null) {
            $query->where('status', $filter->status->value);
        }

        if ($filter->areaId !== null) {
            $query->where('area_id', $filter->areaId);
        }

        return $query
            ->orderBy('code')
            ->orderBy('id')
            ->paginate($filter->perPage);
    }

    public function createRaft(User $user, CreateRaftData $data): Raft
    {
        $farm = $this->requireOwnedFarm($user);

        return DB::transaction(function () use ($farm, $data): Raft {
            $raft = new Raft([
                'code' => $data->code,
                'name' => $data->name,
                'area_id' => $data->areaId,
                'latitude' => $data->latitude,
                'longitude' => $data->longitude,
                'note' => $data->note,
            ]);
            $raft->farm_id = $farm->id;
            $raft->location_visibility = RaftLocationVisibility::AreaOnly;
            $raft->status = RaftStatus::Active;
            $raft->save();

            return $raft->load('area');
        });
    }

    public function getRaft(Raft $raft): Raft
    {
        return $raft->loadMissing('area');
    }

    public function updateRaft(Raft $raft, UpdateRaftData $data): Raft
    {
        return DB::transaction(function () use ($raft, $data): Raft {
            $raft->fill($data->fields);

            if ($raft->isDirty()) {
                $areaChanged = $raft->isDirty('area_id');
                $raft->save();

                // ADR-0004 (S2-Q2): đồng bộ area_id cho các tin gắn bè chưa closed & chưa xóa mềm.
                if ($areaChanged) {
                    SupplyListing::query()
                        ->where('raft_id', $raft->id)
                        ->where('status', '!=', SupplyListingStatus::Closed->value)
                        ->update([
                            'area_id' => $raft->area_id,
                            'updated_at' => now(),
                        ]);
                }
            }

            return Raft::query()
                ->with('area')
                ->findOrFail($raft->id);
        });
    }

    public function deactivateRaft(Raft $raft, ?int $actorUserId = null, ?string $ipAddress = null): Raft
    {
        return $this->transactionRunner->run(function () use ($raft, $actorUserId, $ipAddress): Raft {
            $locked = Raft::query()
                ->with('farm')
                ->whereKey($raft->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === RaftStatus::Inactive) {
                throw new BusinessConflictException(__('raft.already_inactive'));
            }

            $locked->status = RaftStatus::Inactive;
            $locked->save();

            $resolvedActorId = $actorUserId ?? $locked->farm?->owner_user_id;

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::RaftDeactivated,
                entityType: AuditEntityType::Raft,
                entityId: $locked->id,
                actorUserId: $resolvedActorId,
                oldValues: ['status' => RaftStatus::Active->value],
                newValues: ['status' => RaftStatus::Inactive->value],
                ipAddress: $ipAddress,
            ));

            // ADR-0004 (S2-Q5) & S4-H (ADR-0006 §15): đọc thường danh sách ID rồi khóa từng tin đăng theo PK
            // (tránh khóa đọc theo khoảng ORDER BY ... FOR UPDATE trên cột thường).
            $openListingIds = SupplyListing::query()
                ->where('raft_id', $locked->id)
                ->where('status', SupplyListingStatus::Open->value)
                ->orderBy('id')
                ->pluck('id');

            foreach ($openListingIds as $openListingId) {
                $openListing = SupplyListing::query()
                    ->whereKey((int) $openListingId)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $openListing instanceof SupplyListing
                    || $openListing->raft_id !== $locked->id
                    || $openListing->status !== SupplyListingStatus::Open
                ) {
                    continue;
                }

                $openListing->status = SupplyListingStatus::PendingReview;
                $openListing->save();

                $this->auditLogService->record(new AuditLogEntry(
                    action: AuditAction::ListingReturnedToPendingReview,
                    entityType: AuditEntityType::SupplyListing,
                    entityId: $openListing->id,
                    actorUserId: $resolvedActorId,
                    oldValues: ['status' => SupplyListingStatus::Open->value],
                    newValues: [
                        'status' => SupplyListingStatus::PendingReview->value,
                        'reason' => 'raft_deactivated',
                        'raft_id' => $locked->id,
                    ],
                    ipAddress: $ipAddress,
                ));
            }

            return $locked->load('area');
        }, 'raft.deactivate');
    }

    public function activateRaft(Raft $raft): Raft
    {
        return DB::transaction(function () use ($raft): Raft {
            $locked = Raft::query()
                ->whereKey($raft->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === RaftStatus::Active) {
                throw new BusinessConflictException(__('raft.already_active'));
            }

            $locked->status = RaftStatus::Active;
            $locked->save();

            return $locked->load('area');
        });
    }

    private function requireOwnedFarm(User $user): Farm
    {
        $farm = Farm::query()
            ->where('owner_user_id', $user->id)
            ->first();

        if (! $farm instanceof Farm) {
            throw new BusinessConflictException(__('raft.farm_required'));
        }

        return $farm;
    }
}
