<?php

declare(strict_types=1);

namespace App\Services\Supply;

use App\Data\Audit\AuditLogEntry;
use App\Data\Supply\ListAdminSupplyListingsFilterData;
use App\Data\Supply\ModerateSupplyListingData;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\ListingReviewAction;
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Models\ListingReview;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\DecimalQuantity;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class AdminSupplyListingService
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    /**
     * @var list<string>
     */
    private const LIST_RELATIONS = [
        'farm.area',
        'area',
        'species',
        'sizeGrade',
        'raft.area',
        'images',
    ];

    /**
     * @var list<string>
     */
    private const DETAIL_RELATIONS = [
        'farm.area',
        'area',
        'species',
        'sizeGrade',
        'raft.area',
        'images',
        'reviews.admin',
    ];

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @return LengthAwarePaginator<int, SupplyListing>
     */
    public function listForAdmin(ListAdminSupplyListingsFilterData $filter): LengthAwarePaginator
    {
        $query = SupplyListing::query()
            ->with(self::LIST_RELATIONS);

        if ($filter->status !== null) {
            $query->where('status', $filter->status->value);
        }

        if ($filter->farmId !== null) {
            $query->where('farm_id', $filter->farmId);
        }

        if ($filter->speciesId !== null) {
            $query->where('species_id', $filter->speciesId);
        }

        if ($filter->areaId !== null) {
            $query->where('area_id', $filter->areaId);
        }

        if ($filter->status === SupplyListingStatus::PendingReview) {
            $query->orderBy('updated_at')->orderBy('id');
        } else {
            $query->orderByDesc('created_at')->orderByDesc('id');
        }

        return $query->paginate($filter->perPage);
    }

    public function getForAdmin(SupplyListing $listing): SupplyListing
    {
        return $listing->loadMissing(self::DETAIL_RELATIONS);
    }

    public function approveListing(
        User $admin,
        SupplyListing $listing,
        ModerateSupplyListingData $data,
    ): SupplyListing {
        return DB::transaction(function () use ($admin, $listing, $data): SupplyListing {
            $locked = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SupplyListingStatus::PendingReview) {
                throw new BusinessConflictException(__('supply.admin_cannot_approve'));
            }

            $previousStatus = $locked->status->value;
            $targetStatus = DecimalQuantity::isGreaterThanZero(DecimalQuantity::normalize($locked->available_quantity_kg))
                ? SupplyListingStatus::Open
                : SupplyListingStatus::SoldOut;
            $now = now();

            $locked->status = $targetStatus;
            $locked->published_at = $now;
            $locked->rejected_reason = null;
            $locked->save();

            ListingReview::query()->create([
                'listing_id' => $locked->id,
                'admin_id' => $admin->id,
                'action' => ListingReviewAction::Approve->value,
                'reason' => $data->reason,
                'created_at' => $now,
            ]);

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::ListingApprove,
                entityType: AuditEntityType::SupplyListing,
                entityId: $locked->id,
                actorUserId: $admin->id,
                oldValues: ['status' => $previousStatus],
                newValues: [
                    'status' => $targetStatus->value,
                    'reason' => $data->reason,
                ],
                ipAddress: $data->ipAddress,
            ));

            return SupplyListing::query()
                ->with(self::DETAIL_RELATIONS)
                ->findOrFail($locked->id);
        });
    }

    public function rejectListing(
        User $admin,
        SupplyListing $listing,
        ModerateSupplyListingData $data,
    ): SupplyListing {
        return DB::transaction(function () use ($admin, $listing, $data): SupplyListing {
            $locked = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SupplyListingStatus::PendingReview) {
                throw new BusinessConflictException(__('supply.admin_cannot_reject'));
            }

            $previousStatus = $locked->status->value;
            $now = now();

            $locked->status = SupplyListingStatus::Rejected;
            $locked->rejected_reason = $data->reason;
            $locked->save();

            ListingReview::query()->create([
                'listing_id' => $locked->id,
                'admin_id' => $admin->id,
                'action' => ListingReviewAction::Reject->value,
                'reason' => $data->reason,
                'created_at' => $now,
            ]);

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::ListingReject,
                entityType: AuditEntityType::SupplyListing,
                entityId: $locked->id,
                actorUserId: $admin->id,
                oldValues: ['status' => $previousStatus],
                newValues: [
                    'status' => SupplyListingStatus::Rejected->value,
                    'reason' => $data->reason,
                ],
                ipAddress: $data->ipAddress,
            ));

            return SupplyListing::query()
                ->with(self::DETAIL_RELATIONS)
                ->findOrFail($locked->id);
        });
    }

    public function hideListing(
        User $admin,
        SupplyListing $listing,
        ModerateSupplyListingData $data,
    ): SupplyListing {
        return DB::transaction(function () use ($admin, $listing, $data): SupplyListing {
            $locked = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SupplyListingStatus::Open && $locked->status !== SupplyListingStatus::SoldOut) {
                throw new BusinessConflictException(__('supply.admin_cannot_hide'));
            }

            $previousStatus = $locked->status->value;
            $now = now();

            $locked->status = SupplyListingStatus::Hidden;
            $locked->save();

            ListingReview::query()->create([
                'listing_id' => $locked->id,
                'admin_id' => $admin->id,
                'action' => ListingReviewAction::Hide->value,
                'reason' => $data->reason,
                'created_at' => $now,
            ]);

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::ListingHide,
                entityType: AuditEntityType::SupplyListing,
                entityId: $locked->id,
                actorUserId: $admin->id,
                oldValues: ['status' => $previousStatus],
                newValues: [
                    'status' => SupplyListingStatus::Hidden->value,
                    'reason' => $data->reason,
                ],
                ipAddress: $data->ipAddress,
            ));

            return SupplyListing::query()
                ->with(self::DETAIL_RELATIONS)
                ->findOrFail($locked->id);
        });
    }

    public function unhideListing(
        User $admin,
        SupplyListing $listing,
        ModerateSupplyListingData $data,
    ): SupplyListing {
        return DB::transaction(function () use ($admin, $listing, $data): SupplyListing {
            $locked = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SupplyListingStatus::Hidden) {
                throw new BusinessConflictException(__('supply.admin_cannot_unhide'));
            }

            $previousStatus = $locked->status->value;
            $targetStatus = DecimalQuantity::isGreaterThanZero(DecimalQuantity::normalize($locked->available_quantity_kg))
                ? SupplyListingStatus::Open
                : SupplyListingStatus::SoldOut;
            $now = now();

            $locked->status = $targetStatus;
            $locked->save();

            ListingReview::query()->create([
                'listing_id' => $locked->id,
                'admin_id' => $admin->id,
                'action' => ListingReviewAction::Unhide->value,
                'reason' => $data->reason,
                'created_at' => $now,
            ]);

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::ListingUnhide,
                entityType: AuditEntityType::SupplyListing,
                entityId: $locked->id,
                actorUserId: $admin->id,
                oldValues: ['status' => $previousStatus],
                newValues: [
                    'status' => $targetStatus->value,
                    'reason' => $data->reason,
                ],
                ipAddress: $data->ipAddress,
            ));

            return SupplyListing::query()
                ->with(self::DETAIL_RELATIONS)
                ->findOrFail($locked->id);
        });
    }
}
