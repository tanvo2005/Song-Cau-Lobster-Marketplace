<?php

declare(strict_types=1);

namespace App\Services\Supply;

use App\Data\Supply\CreateSupplyListingData;
use App\Data\Supply\ListSupplyListingsFilterData;
use App\Data\Supply\ReopenSupplyListingData;
use App\Data\Supply\UpdateSupplyListingData;
use App\Data\Supply\UpdateSupplyListingQuantityData;
use App\Enums\RaftStatus;
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Models\Farm;
use App\Models\Raft;
use App\Models\SupplyListing;
use App\Models\User;
use App\Support\DecimalQuantity;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SupplyListingService
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    /**
     * @var list<string>
     */
    private const EAGER_RELATIONS = [
        'area',
        'species',
        'sizeGrade',
        'raft.area',
        'images',
    ];

    /**
     * @var list<string>
     */
    private const CORE_MODERATION_FIELDS = [
        'title',
        'description',
        'species_id',
        'size_grade_id',
        'raft_id',
        'reference_price',
    ];

    /**
     * @return LengthAwarePaginator<int, SupplyListing>
     */
    public function listOwnedListings(User $user, ListSupplyListingsFilterData $filter): LengthAwarePaginator
    {
        $farm = $this->requireOwnedFarm($user);

        $query = SupplyListing::query()
            ->with(self::EAGER_RELATIONS)
            ->where('farm_id', $farm->id);

        if ($filter->status !== null) {
            $query->where('status', $filter->status->value);
        }

        if ($filter->speciesId !== null) {
            $query->where('species_id', $filter->speciesId);
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filter->perPage);
    }

    public function createListing(User $user, CreateSupplyListingData $data): SupplyListing
    {
        $farm = $this->requireOwnedFarm($user);

        return DB::transaction(function () use ($farm, $data): SupplyListing {
            $areaId = $this->resolveDerivedAreaId($farm, $data->raftId);

            $listing = new SupplyListing([
                'raft_id' => $data->raftId,
                'species_id' => $data->speciesId,
                'size_grade_id' => $data->sizeGradeId,
                'title' => $data->title,
                'description' => $data->description,
                'reference_price' => $data->referencePrice,
                'expected_quantity_kg' => $data->expectedQuantityKg,
                'available_quantity_kg' => $data->availableQuantityKg,
                'expected_harvest_date' => $data->expectedHarvestDate,
            ]);
            $listing->farm_id = $farm->id;
            $listing->area_id = $areaId;
            $listing->status = SupplyListingStatus::Draft;
            $listing->rejected_reason = null;
            $listing->published_at = null;
            $listing->closed_at = null;
            $listing->save();

            return $listing->load(self::EAGER_RELATIONS);
        });
    }

    public function getListing(SupplyListing $listing): SupplyListing
    {
        return $listing->loadMissing(self::EAGER_RELATIONS);
    }

    public function updateListing(SupplyListing $listing, UpdateSupplyListingData $data): SupplyListing
    {
        return DB::transaction(function () use ($listing, $data): SupplyListing {
            $locked = SupplyListing::query()
                ->with('farm')
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->status->isEditableByFarmer()) {
                throw new BusinessConflictException(__('supply.not_editable'));
            }

            $fields = $data->fields;

            $resultingExpected = isset($fields['expected_quantity_kg'])
                ? (string) $fields['expected_quantity_kg']
                : DecimalQuantity::normalize($locked->expected_quantity_kg);

            $resultingAvailable = isset($fields['available_quantity_kg'])
                ? (string) $fields['available_quantity_kg']
                : DecimalQuantity::normalize($locked->available_quantity_kg);

            if (DecimalQuantity::compare($resultingAvailable, $resultingExpected) === 1) {
                throw ValidationException::withMessages([
                    'available_quantity_kg' => [__('supply.available_exceeds_expected')],
                ]);
            }

            $coreChanged = $this->hasCoreFieldChanges($locked, $fields);

            if (array_key_exists('raft_id', $fields)) {
                $farm = $locked->farm;
                if (! $farm instanceof Farm) {
                    throw new BusinessConflictException(__('supply.farm_required'));
                }

                $newRaftId = $fields['raft_id'] === null ? null : (int) $fields['raft_id'];
                $locked->area_id = $this->resolveDerivedAreaId($farm, $newRaftId);
            }

            $locked->fill($fields);

            if ($locked->status->requiresReReviewOnCoreChange()) {
                if ($coreChanged) {
                    $locked->status = SupplyListingStatus::PendingReview;
                } elseif ($locked->status === SupplyListingStatus::Open && DecimalQuantity::isZero($resultingAvailable)) {
                    $locked->status = SupplyListingStatus::SoldOut;
                }
            }

            if ($locked->isDirty()) {
                $locked->save();
            }

            return SupplyListing::query()
                ->with(self::EAGER_RELATIONS)
                ->findOrFail($locked->id);
        });
    }

    public function updateQuantity(SupplyListing $listing, UpdateSupplyListingQuantityData $data): SupplyListing
    {
        return DB::transaction(function () use ($listing, $data): SupplyListing {
            $locked = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->status->allowsQuickQuantityUpdate()) {
                throw new BusinessConflictException(__('supply.quantity_not_updatable'));
            }

            $resultingExpected = $data->expectedQuantityKg ?? DecimalQuantity::normalize($locked->expected_quantity_kg);
            $resultingAvailable = $data->availableQuantityKg ?? DecimalQuantity::normalize($locked->available_quantity_kg);

            if (DecimalQuantity::compare($resultingAvailable, $resultingExpected) === 1) {
                throw ValidationException::withMessages([
                    'available_quantity_kg' => [__('supply.available_exceeds_expected')],
                ]);
            }

            $locked->expected_quantity_kg = $resultingExpected;
            $locked->available_quantity_kg = $resultingAvailable;

            if ($locked->status === SupplyListingStatus::Open && DecimalQuantity::isZero($resultingAvailable)) {
                $locked->status = SupplyListingStatus::SoldOut;
            }

            if ($locked->isDirty()) {
                $locked->save();
            }

            return SupplyListing::query()
                ->with(self::EAGER_RELATIONS)
                ->findOrFail($locked->id);
        });
    }

    public function submitListing(SupplyListing $listing): SupplyListing
    {
        return DB::transaction(function () use ($listing): SupplyListing {
            $locked = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->status->canSubmit()) {
                throw new BusinessConflictException(__('supply.cannot_submit'));
            }

            if (! DecimalQuantity::isGreaterThanZero(DecimalQuantity::normalize($locked->available_quantity_kg))) {
                throw ValidationException::withMessages([
                    'available_quantity_kg' => [__('supply.submit_requires_positive_available')],
                ]);
            }

            $locked->status = SupplyListingStatus::PendingReview;
            $locked->rejected_reason = null;
            $locked->save();

            return SupplyListing::query()
                ->with(self::EAGER_RELATIONS)
                ->findOrFail($locked->id);
        });
    }

    public function markSoldOut(SupplyListing $listing): SupplyListing
    {
        return DB::transaction(function () use ($listing): SupplyListing {
            $locked = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SupplyListingStatus::Open) {
                throw new BusinessConflictException(__('supply.cannot_mark_sold_out'));
            }

            $locked->status = SupplyListingStatus::SoldOut;
            $locked->save();

            return SupplyListing::query()
                ->with(self::EAGER_RELATIONS)
                ->findOrFail($locked->id);
        });
    }

    public function reopenListing(SupplyListing $listing, ReopenSupplyListingData $data): SupplyListing
    {
        return DB::transaction(function () use ($listing, $data): SupplyListing {
            $locked = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SupplyListingStatus::SoldOut) {
                throw new BusinessConflictException(__('supply.cannot_reopen'));
            }

            $expected = DecimalQuantity::normalize($locked->expected_quantity_kg);
            $resultingAvailable = $data->availableQuantityKg ?? DecimalQuantity::normalize($locked->available_quantity_kg);

            if (! DecimalQuantity::isGreaterThanZero($resultingAvailable)) {
                throw ValidationException::withMessages([
                    'available_quantity_kg' => [__('supply.reopen_requires_positive_available')],
                ]);
            }

            if (DecimalQuantity::compare($resultingAvailable, $expected) === 1) {
                throw ValidationException::withMessages([
                    'available_quantity_kg' => [__('supply.available_exceeds_expected')],
                ]);
            }

            $locked->available_quantity_kg = $resultingAvailable;
            $locked->status = SupplyListingStatus::Open;
            $locked->save();

            return SupplyListing::query()
                ->with(self::EAGER_RELATIONS)
                ->findOrFail($locked->id);
        });
    }

    public function closeListing(SupplyListing $listing): SupplyListing
    {
        return DB::transaction(function () use ($listing): SupplyListing {
            $locked = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->status->canClose()) {
                throw new BusinessConflictException(__('supply.cannot_close'));
            }

            $locked->status = SupplyListingStatus::Closed;
            $locked->closed_at = now();
            $locked->save();

            return SupplyListing::query()
                ->with(self::EAGER_RELATIONS)
                ->findOrFail($locked->id);
        });
    }

    public function deleteListing(SupplyListing $listing): void
    {
        DB::transaction(function () use ($listing): void {
            $locked = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->status->canDelete()) {
                throw new BusinessConflictException(__('supply.cannot_delete'));
            }

            $locked->delete();
        });
    }

    public function requireOwnedFarm(User $user): Farm
    {
        $farm = Farm::query()
            ->where('owner_user_id', $user->id)
            ->first();

        if (! $farm instanceof Farm) {
            throw new BusinessConflictException(__('supply.farm_required'));
        }

        return $farm;
    }

    private function resolveDerivedAreaId(Farm $farm, ?int $raftId): int
    {
        if ($raftId === null) {
            return $farm->area_id;
        }

        $raft = Raft::query()
            ->where('id', $raftId)
            ->where('farm_id', $farm->id)
            ->where('status', RaftStatus::Active->value)
            ->first();

        if (! $raft instanceof Raft) {
            throw ValidationException::withMessages([
                'raft_id' => [__('supply.invalid_raft')],
            ]);
        }

        return $raft->area_id;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function hasCoreFieldChanges(SupplyListing $listing, array $fields): bool
    {
        foreach (self::CORE_MODERATION_FIELDS as $field) {
            if (! array_key_exists($field, $fields)) {
                continue;
            }

            $currentValue = $listing->getAttribute($field);
            $newValue = $fields[$field];

            if ($currentValue !== $newValue) {
                return true;
            }
        }

        return false;
    }
}
