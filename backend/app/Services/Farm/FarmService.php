<?php

declare(strict_types=1);

namespace App\Services\Farm;

use App\Data\Audit\AuditLogEntry;
use App\Data\Farm\CreateFarmData;
use App\Data\Farm\UpdateFarmData;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\FarmVerificationStatus;
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Farm;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\TransactionRunner;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class FarmService
{
    private const VERIFIED_IDENTITY_AUDIT_FIELDS = [
        'name',
        'representative_name',
        'address',
        'area_id',
    ];

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    public function getOwnedFarm(User $user): Farm
    {
        $farm = Farm::query()
            ->with('area')
            ->where('owner_user_id', $user->id)
            ->first();

        if (! $farm instanceof Farm) {
            throw new ResourceNotFoundException(__('farm.not_found'));
        }

        return $farm;
    }

    public function createFarm(User $user, CreateFarmData $data): Farm
    {
        try {
            return $this->transactionRunner->run(function () use ($user, $data): Farm {
                // S4-H (ADR-0006 §15): khóa dòng users theo PK làm mutex thay vì khóa UK chưa tồn tại trên farms (tránh gap lock).
                User::query()
                    ->whereKey($user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $alreadyExists = Farm::withTrashed()
                    ->where('owner_user_id', $user->id)
                    ->exists();

                if ($alreadyExists) {
                    throw new BusinessConflictException(__('farm.already_exists'));
                }

                $farm = new Farm([
                    'name' => $data->name,
                    'representative_name' => $data->representativeName,
                    'phone' => $data->phone,
                    'address' => $data->address,
                    'area_id' => $data->areaId,
                    'description' => $data->description,
                ]);
                $farm->owner_user_id = $user->id;
                $farm->verification_status = FarmVerificationStatus::Unsubmitted;
                $farm->verified_at = null;
                $farm->save();

                return $farm->load('area');
            }, 'farm.create');
        } catch (UniqueConstraintViolationException) {
            throw new BusinessConflictException(__('farm.already_exists'));
        }
    }

    public function updateFarm(Farm $farm, UpdateFarmData $data): Farm
    {
        return DB::transaction(function () use ($farm, $data): Farm {
            $originalIdentityValues = [];
            foreach (self::VERIFIED_IDENTITY_AUDIT_FIELDS as $field) {
                $originalIdentityValues[$field] = $farm->getAttribute($field);
            }

            $farm->fill($data->fields);

            if ($farm->isDirty()) {
                $areaChanged = $farm->isDirty('area_id');
                $dirtyIdentityFields = array_values(array_intersect(
                    array_keys($farm->getDirty()),
                    self::VERIFIED_IDENTITY_AUDIT_FIELDS
                ));

                $farm->save();

                // ADR-0004 (S2-Q2): đồng bộ area_id cho các tin cấp hộ (raft_id IS NULL) chưa closed & chưa xóa mềm.
                if ($areaChanged) {
                    SupplyListing::query()
                        ->where('farm_id', $farm->id)
                        ->whereNull('raft_id')
                        ->where('status', '!=', SupplyListingStatus::Closed->value)
                        ->update([
                            'area_id' => $farm->area_id,
                            'updated_at' => now(),
                        ]);
                }

                // ADR-0004 (S2-Q8): giữ nguyên trạng thái verified nhưng ghi audit_logs khi đổi thông tin định danh.
                if ($farm->verification_status === FarmVerificationStatus::Verified && $dirtyIdentityFields !== []) {
                    $oldValues = [];
                    $newValues = [];

                    foreach ($dirtyIdentityFields as $field) {
                        $oldValues[$field] = $originalIdentityValues[$field];
                        $newValues[$field] = $farm->getAttribute($field);
                    }

                    $this->auditLogService->record(new AuditLogEntry(
                        action: AuditAction::FarmUpdatedAfterVerified,
                        entityType: AuditEntityType::Farm,
                        entityId: $farm->id,
                        actorUserId: $data->actorUserId ?? $farm->owner_user_id,
                        oldValues: $oldValues,
                        newValues: $newValues,
                        ipAddress: $data->ipAddress,
                    ));
                }
            }

            return Farm::query()
                ->with('area')
                ->findOrFail($farm->id);
        });
    }
}
