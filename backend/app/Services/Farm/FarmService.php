<?php

declare(strict_types=1);

namespace App\Services\Farm;

use App\Data\Farm\CreateFarmData;
use App\Data\Farm\UpdateFarmData;
use App\Enums\FarmVerificationStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class FarmService
{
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
            return DB::transaction(function () use ($user, $data): Farm {
                $alreadyExists = Farm::withTrashed()
                    ->where('owner_user_id', $user->id)
                    ->lockForUpdate()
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
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessConflictException(__('farm.already_exists'));
        }
    }

    public function updateFarm(Farm $farm, UpdateFarmData $data): Farm
    {
        return DB::transaction(function () use ($farm, $data): Farm {
            $farm->fill($data->fields);

            if ($farm->isDirty()) {
                $farm->save();
            }

            return Farm::query()
                ->with('area')
                ->findOrFail($farm->id);
        });
    }
}
