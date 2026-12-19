<?php

declare(strict_types=1);

namespace App\Services\Rfq;

use App\Data\Audit\AuditLogEntry;
use App\Data\Rfq\CreateRfqData;
use App\Data\Rfq\ListRfqsFilterData;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\RfqStatus;
use App\Enums\RoleCode;
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Farm;
use App\Models\Rfq;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RfqService
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    private const MAX_CODE_GENERATION_ATTEMPTS = 5;

    private const CODE_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    private const CODE_SUFFIX_LENGTH = 6;

    private const MYSQL_DUPLICATE_KEY_CODE = 1062;

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Rfq>
     */
    public function listForUser(User $user, ListRfqsFilterData $filter): LengthAwarePaginator
    {
        $query = $this->scopedReadQueryForUser($user);

        if ($query === null) {
            return new LengthAwarePaginator(
                items: [],
                total: 0,
                perPage: $filter->perPage,
                currentPage: Paginator::resolveCurrentPage(),
                options: ['path' => Paginator::resolveCurrentPath()],
            );
        }

        if (count($filter->statuses) === 1) {
            $query->where('status', $filter->statuses[0]->value);
        } elseif (count($filter->statuses) > 1) {
            $query->whereIn(
                'status',
                array_map(static fn (RfqStatus $status): string => $status->value, $filter->statuses),
            );
        }

        if ($filter->listingId !== null) {
            $query->where('listing_id', $filter->listingId);
        }

        return $query
            ->with(['latestQuotation.proposer'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filter->perPage);
    }

    /**
     * Lấy chi tiết một RFQ trong phạm vi bên liên quan (TRADER chủ RFQ hoặc FARMER chủ seller_farm).
     * ID không hợp lệ, không tồn tại hoặc không thuộc người gọi đều trả 404 thống nhất (ADR-0006, Q-S4-8).
     */
    public function findForUserOrFail(User $user, string $rawRfqId): Rfq
    {
        if (preg_match('/^[1-9]\d*$/', $rawRfqId) !== 1) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $validatedId = filter_var($rawRfqId, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($validatedId === false) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $query = $this->scopedReadQueryForUser($user);
        if ($query === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $rfq = $query
            ->with(['quotations.proposer'])
            ->whereKey($validatedId)
            ->first();
        if ($rfq === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return $rfq;
    }

    /**
     * @return Builder<Rfq>|null
     */
    private function scopedReadQueryForUser(User $user): ?Builder
    {
        $user->loadMissing('role');

        $query = Rfq::query();

        if ($user->hasRole(RoleCode::Trader)) {
            return $query->where('buyer_id', $user->id)
                ->with([
                    'listing' => static function (BelongsTo $relation): void {
                        $relation->withTrashed()->with('area');
                    },
                    'species',
                    'sizeGrade',
                    'sellerFarm' => static function (BelongsTo $relation): void {
                        $relation->withTrashed()->with('area');
                    },
                ]);
        }

        // Hộ nuôi: tìm hộ (gồm cả xóa mềm để không mất lịch sử giao dịch RFQ đã phát sinh)
        $farmId = Farm::withTrashed()
            ->where('owner_user_id', $user->id)
            ->value('id');

        if ($farmId === null) {
            return null;
        }

        return $query->where('seller_farm_id', (int) $farmId)
            ->with([
                'listing' => static function (BelongsTo $relation): void {
                    $relation->withTrashed()->with('area');
                },
                'species',
                'sizeGrade',
                'buyer' => static function (BelongsTo $relation): void {
                    $relation->withTrashed()->with('traderProfile');
                },
            ]);
    }

    public function createRfq(User $buyer, CreateRfqData $data, ?string $ipAddress = null): Rfq
    {
        /** @var Rfq $rfq */
        $rfq = DB::transaction(function () use ($buyer, $data, $ipAddress): Rfq {
            // Bắt buộc giữ lockForUpdate() trên supply_listings là truy vấn đầu tiên trong transaction
            // (không có truy vấn đọc thường nào trước dòng này) để read view InnoDB hình thành sau khi giữ khóa,
            // bảo đảm nhìn thấy RFQ vừa commit của tiến trình khác; uq_rfq_active_buyer_listing ở DB vẫn là chốt chặn cuối.
            $listing = SupplyListing::query()
                ->whereKey($data->listingId)
                ->lockForUpdate()
                ->first();

            if ($listing === null) {
                throw new ResourceNotFoundException(__('validation.not_found'));
            }

            $farm = Farm::query()
                ->whereKey($listing->farm_id)
                ->first();

            if ($farm === null) {
                throw new ResourceNotFoundException(__('validation.not_found'));
            }

            if ($listing->status !== SupplyListingStatus::Open) {
                throw new BusinessConflictException(__('rfq.listing_not_open'));
            }

            $hasActiveRfq = Rfq::query()
                ->where('buyer_id', $buyer->id)
                ->where('listing_id', $listing->id)
                ->whereIn('status', RfqStatus::activeValues())
                ->exists();

            if ($hasActiveRfq) {
                throw new BusinessConflictException(__('rfq.duplicate_active'));
            }

            $resolvedSizeGradeId = $this->resolveSizeGradeId($listing, $data->sizeGradeId);

            $sentAt = now();
            $validityDays = max(1, (int) config('rfq.rfq_validity_days', 7));
            $expiresAt = $sentAt->copy()->addDays($validityDays);

            $rfq = $this->persistRfqWithUniqueCode(
                buyer: $buyer,
                listing: $listing,
                resolvedSizeGradeId: $resolvedSizeGradeId,
                data: $data,
                sentAt: $sentAt,
                expiresAt: $expiresAt,
            );

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::RfqCreate,
                entityType: AuditEntityType::Rfq,
                entityId: $rfq->id,
                actorUserId: $buyer->id,
                newValues: [
                    'code' => $rfq->code,
                    'listing_id' => $rfq->listing_id,
                    'seller_farm_id' => $rfq->seller_farm_id,
                    'species_id' => $rfq->species_id,
                    'size_grade_id' => $rfq->size_grade_id,
                    'requested_quantity_kg' => $rfq->requested_quantity_kg,
                    'target_unit_price' => $rfq->target_unit_price,
                    'needed_by_date' => $rfq->needed_by_date?->format('Y-m-d'),
                    'expires_at' => $rfq->expires_at?->toISOString(),
                    'status' => $rfq->status->value,
                ],
                ipAddress: $ipAddress,
            ));

            return $rfq;
        });

        return $rfq->load([
            'listing',
            'species',
            'sizeGrade',
            'sellerFarm.area',
            'buyer.traderProfile',
        ]);
    }

    private function resolveSizeGradeId(SupplyListing $listing, ?int $requestedSizeGradeId): ?int
    {
        /** @var int|null $listingSizeGradeId */
        $listingSizeGradeId = $listing->getAttribute('size_grade_id');

        if ($listingSizeGradeId !== null) {
            if ($requestedSizeGradeId !== null && $requestedSizeGradeId !== $listingSizeGradeId) {
                throw ValidationException::withMessages([
                    'size_grade_id' => [__('rfq.size_grade_mismatch')],
                ]);
            }

            return $listingSizeGradeId;
        }

        if ($requestedSizeGradeId === null) {
            return null;
        }

        $isActive = SizeGrade::query()
            ->whereKey($requestedSizeGradeId)
            ->where('is_active', true)
            ->exists();

        if (! $isActive) {
            throw ValidationException::withMessages([
                'size_grade_id' => [__('validation.exists', ['attribute' => __('validation.attributes.size_grade_id')])],
            ]);
        }

        return $requestedSizeGradeId;
    }

    private function persistRfqWithUniqueCode(
        User $buyer,
        SupplyListing $listing,
        ?int $resolvedSizeGradeId,
        CreateRfqData $data,
        Carbon $sentAt,
        Carbon $expiresAt,
    ): Rfq {
        $attempt = 0;

        while (true) {
            $attempt++;

            $rfq = new Rfq([
                'listing_id' => $listing->id,
                'size_grade_id' => $resolvedSizeGradeId,
                'requested_quantity_kg' => $data->requestedQuantityKg,
                'target_unit_price' => $data->targetUnitPrice,
                'needed_by_date' => $data->neededByDate,
                'note' => $data->note,
            ]);
            $rfq->code = $this->generateCode($sentAt);
            $rfq->buyer_id = $buyer->id;
            $rfq->seller_farm_id = $listing->farm_id;
            $rfq->species_id = $listing->species_id;
            $rfq->status = RfqStatus::Sent;
            $rfq->sent_at = $sentAt;
            $rfq->expires_at = $expiresAt;

            try {
                $rfq->save();

                return $rfq;
            } catch (QueryException $exception) {
                if ($this->isActiveBuyerListingUniqueViolation($exception)) {
                    throw new BusinessConflictException(__('rfq.duplicate_active'), previous: $exception);
                }

                if (! $this->isUniqueCodeViolation($exception) || $attempt >= self::MAX_CODE_GENERATION_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }

    private function generateCode(Carbon $timestamp): string
    {
        $maxIndex = strlen(self::CODE_ALPHABET) - 1;
        $suffix = '';
        for ($i = 0; $i < self::CODE_SUFFIX_LENGTH; $i++) {
            $suffix .= self::CODE_ALPHABET[random_int(0, $maxIndex)];
        }

        return sprintf('RFQ-%s-%s', $timestamp->format('Ymd'), $suffix);
    }

    private function isActiveBuyerListingUniqueViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : null;
        $message = strtolower($exception->getMessage());

        return $sqlState === '23000'
            && $driverCode === self::MYSQL_DUPLICATE_KEY_CODE
            && (str_contains($message, 'uq_rfq_active_buyer_listing')
                || str_contains($message, 'active_buyer_listing_key'));
    }

    private function isUniqueCodeViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : null;
        $message = strtolower($exception->getMessage());

        return $sqlState === '23000'
            && $driverCode === self::MYSQL_DUPLICATE_KEY_CODE
            && (str_contains($message, 'uq_rfq_code') || str_contains($message, 'rfqs.code'));
    }
}
