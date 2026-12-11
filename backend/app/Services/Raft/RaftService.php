<?php

declare(strict_types=1);

namespace App\Services\Raft;

use App\Data\Raft\CreateRaftData;
use App\Data\Raft\ListRaftsFilterData;
use App\Data\Raft\UpdateRaftData;
use App\Enums\RaftLocationVisibility;
use App\Enums\RaftStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Models\Farm;
use App\Models\Raft;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class RaftService
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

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
                $raft->save();
            }

            return Raft::query()
                ->with('area')
                ->findOrFail($raft->id);
        });
    }

    public function deactivateRaft(Raft $raft): Raft
    {
        return DB::transaction(function () use ($raft): Raft {
            $locked = Raft::query()
                ->whereKey($raft->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === RaftStatus::Inactive) {
                throw new BusinessConflictException(__('raft.already_inactive'));
            }

            $locked->status = RaftStatus::Inactive;
            $locked->save();

            return $locked->load('area');
        });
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
