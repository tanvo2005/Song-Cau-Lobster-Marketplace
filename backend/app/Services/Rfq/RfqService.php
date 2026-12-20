<?php

declare(strict_types=1);

namespace App\Services\Rfq;

use App\Data\Audit\AuditLogEntry;
use App\Data\Rfq\CreateRfqData;
use App\Data\Rfq\ListRfqsFilterData;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\QuotationSide;
use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleCode;
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Farm;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Notification\NotificationService;
use App\Support\TransactionRunner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use LogicException;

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
        private readonly TransactionRunner $transactionRunner,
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
            ->with(['quotations.proposer', 'order:id,rfq_id'])
            ->whereKey($validatedId)
            ->first();
        if ($rfq === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return $rfq;
    }

    /**
     * Xem thông tin liên hệ đối tác (họ tên + SĐT) sau khi RFQ đã accepted (S4-06b, BR23, Q-S4-7).
     * Người ngoài cuộc/ID sai trả 404; RFQ chưa accepted trả 409; mỗi lần xem thành công ghi 1 audit log (không lưu SĐT).
     */
    public function viewPartnerContact(User $user, string $rawRfqId, ?string $ipAddress = null): Rfq
    {
        $rfqId = $this->parsePositiveIdOrFail($rawRfqId);
        $user->loadMissing('role');

        if ($user->hasRole(RoleCode::Trader)) {
            $rfq = Rfq::query()
                ->whereKey($rfqId)
                ->where('buyer_id', $user->id)
                ->with([
                    'sellerFarm' => static function (BelongsTo $relation): void {
                        $relation->withTrashed()->with([
                            'owner' => static function (BelongsTo $ownerRelation): void {
                                $ownerRelation->withTrashed();
                            },
                        ]);
                    },
                ])
                ->first();

            $viewerSide = 'buyer';
            $targetSide = 'seller';
        } elseif ($user->hasRole(RoleCode::Farmer)) {
            $farmId = Farm::withTrashed()
                ->where('owner_user_id', $user->id)
                ->value('id');

            if ($farmId === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            $rfq = Rfq::query()
                ->whereKey($rfqId)
                ->where('seller_farm_id', (int) $farmId)
                ->with([
                    'buyer' => static function (BelongsTo $relation): void {
                        $relation->withTrashed()->with('traderProfile');
                    },
                ])
                ->first();

            $viewerSide = 'seller';
            $targetSide = 'buyer';
        } else {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        if ($rfq === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        if ($rfq->status !== RfqStatus::Accepted) {
            throw new BusinessConflictException(__('rfq.contact_requires_accepted'));
        }

        // Q-S4-7: ghi 1 bản ghi audit mỗi lần xem liên hệ; TUYỆT ĐỐI không lưu SĐT hay PII trong audit
        $this->auditLogService->record(new AuditLogEntry(
            action: AuditAction::RfqContactView,
            entityType: AuditEntityType::Rfq,
            entityId: $rfq->id,
            actorUserId: $user->id,
            newValues: [
                'viewer_side' => $viewerSide,
                'target_side' => $targetSide,
            ],
            ipAddress: $ipAddress,
        ));

        return $rfq;
    }

    /**
     * Nạp đầy đủ quan hệ chi tiết cho RfqDetailResource (chống N+1 và giữ lịch sử khi listing/farm/user xóa mềm).
     */
    public function loadDetailForUser(Rfq $rfq, User $user): Rfq
    {
        $user->loadMissing('role');

        if ($user->hasRole(RoleCode::Trader)) {
            return $rfq->load([
                'listing' => static function (BelongsTo $relation): void {
                    $relation->withTrashed()->with('area');
                },
                'species',
                'sizeGrade',
                'quotations.proposer',
                'sellerFarm' => static function (BelongsTo $relation): void {
                    $relation->withTrashed()->with('area');
                },
            ]);
        }

        return $rfq->load([
            'listing' => static function (BelongsTo $relation): void {
                $relation->withTrashed()->with('area');
            },
            'species',
            'sizeGrade',
            'quotations.proposer',
            'buyer' => static function (BelongsTo $relation): void {
                $relation->withTrashed()->with('traderProfile');
            },
        ]);
    }

    /**
     * Hộ nuôi từ chối RFQ đang ở trạng thái sent (chưa có báo giá V1 — Q-S4-15, Q-S4-5(c)).
     * Chỉ khóa dòng rfqs theo PK (không khóa supply_listings).
     */
    public function rejectRfq(
        User $farmer,
        string $rawRfqId,
        string $reason,
        ?string $ipAddress = null,
    ): Rfq {
        $rfqId = $this->parsePositiveIdOrFail($rawRfqId);

        $farmId = Farm::withTrashed()
            ->where('owner_user_id', $farmer->id)
            ->value('id');

        if ($farmId === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        /** @var Rfq $rfq */
        $rfq = $this->transactionRunner->run(function () use ($farmer, $rfqId, $farmId, $reason, $ipAddress): Rfq {
            // Luật khóa ADR-0006 §15: câu đầu tiên là khóa dòng rfqs theo PK; không khóa supply_listings theo Q-S4-5(c).
            $rfq = Rfq::query()
                ->whereKey($rfqId)
                ->where('seller_farm_id', (int) $farmId)
                ->lockForUpdate()
                ->first();

            if ($rfq === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            $now = now();

            // Thứ tự báo lỗi 409 cố định: (i) không ở trạng thái sent -> (ii) quá hạn expires_at <= now
            if ($rfq->status !== RfqStatus::Sent) {
                throw new BusinessConflictException(__('rfq.not_awaiting_initial_response'));
            }

            if ($rfq->expires_at !== null && $rfq->expires_at->lte($now)) {
                throw new BusinessConflictException(__('rfq.expired_reject'));
            }

            $previousStatus = $rfq->status->value;

            $rfq->status = RfqStatus::Rejected;
            $rfq->closed_by = $farmer->id;
            $rfq->close_reason = $reason;
            $rfq->closed_at = $now;
            $rfq->save();

            // Không lưu lý do (văn bản tự do) vào audit_logs
            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::RfqReject,
                entityType: AuditEntityType::Rfq,
                entityId: $rfq->id,
                actorUserId: $farmer->id,
                oldValues: [
                    'status' => $previousStatus,
                ],
                newValues: [
                    'status' => RfqStatus::Rejected->value,
                ],
                ipAddress: $ipAddress,
            ));

            return $rfq;
        }, 'rfq.reject');

        return $this->loadDetailForUser($rfq, $farmer);
    }

    /**
     * Thương lái hủy RFQ đang hoạt động (sent/quoted/responding — Q-S4-5(c), Q-S4-11).
     * Đóng báo giá đang sent (nếu có) thành rejected (của hộ nuôi) hoặc withdrawn (của chính thương lái)
     * trong cùng transaction để giữ bất biến: RFQ kết thúc không còn quotation sent.
     */
    public function cancelRfq(
        User $buyer,
        string $rawRfqId,
        ?string $reason,
        ?string $ipAddress = null,
    ): Rfq {
        $rfqId = $this->parsePositiveIdOrFail($rawRfqId);

        /** @var Rfq $rfq */
        $rfq = $this->transactionRunner->run(function () use ($buyer, $rfqId, $reason, $ipAddress): Rfq {
            // Luật khóa ADR-0006 §15: câu đầu tiên là khóa dòng rfqs theo PK (mutex);
            // không khóa supply_listings theo Q-S4-5(c).
            $rfq = Rfq::query()
                ->whereKey($rfqId)
                ->where('buyer_id', $buyer->id)
                ->lockForUpdate()
                ->first();

            if ($rfq === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            $now = now();

            // Thứ tự báo lỗi 409 cố định: (i) RFQ đã kết thúc -> (ii) quá hạn theo mốc hiện hành (Q-S4-11)
            if (
                $rfq->status !== RfqStatus::Sent
                && $rfq->status !== RfqStatus::Quoted
                && $rfq->status !== RfqStatus::Responding
            ) {
                throw new BusinessConflictException(__('rfq.already_terminal_cancel'));
            }

            $previousStatus = $rfq->status->value;
            $activeQuotationId = null;
            $newQuotationStatus = null;

            if ($rfq->status === RfqStatus::Sent) {
                if ($rfq->expires_at !== null && $rfq->expires_at->lte($now)) {
                    throw new BusinessConflictException(__('rfq.expired_cancel'));
                }
            } else {
                // An toàn đọc thường (không khóa) tìm id báo giá sent:
                // mọi thao tác ghi quotations/rfqs đều giữ khóa dòng rfqs trước tiên (mutex),
                // và không có truy vấn đọc thường nào trước khóa rfqs nên ReadView InnoDB luôn nhìn thấy
                // bản ghi mới nhất đã commit mà không tạo gap lock / supremum lock trên quotations.
                $foundActiveId = Quotation::query()
                    ->where('rfq_id', $rfq->id)
                    ->where('status', QuotationStatus::Sent->value)
                    ->value('id');

                if ($foundActiveId === null) {
                    Log::error('RFQ cancel invariant violation: missing active sent quotation for negotiating RFQ.', [
                        'rfq_id' => $rfq->id,
                        'rfq_status' => $rfq->status->value,
                        'actor_user_id' => $buyer->id,
                    ]);

                    throw new LogicException('Invariant violation: negotiating RFQ is missing an active sent quotation.');
                }

                $activeQuotation = Quotation::query()
                    ->whereKey((int) $foundActiveId)
                    ->where('rfq_id', $rfq->id)
                    ->lockForUpdate()
                    ->first();

                // Kiểm tra lại bất biến ngay sau khi khóa theo PK (không được bỏ qua nếu lệch)
                if (
                    $activeQuotation === null
                    || $activeQuotation->rfq_id !== $rfq->id
                    || $activeQuotation->status !== QuotationStatus::Sent
                ) {
                    Log::error('RFQ cancel invariant violation: locked quotation state mismatch.', [
                        'rfq_id' => $rfq->id,
                        'quotation_id' => (int) $foundActiveId,
                        'quotation_status' => $activeQuotation?->status->value,
                        'actor_user_id' => $buyer->id,
                    ]);

                    throw new LogicException('Invariant violation: locked quotation is not in sent status for this RFQ.');
                }

                // Q-S4-11: khi RFQ đã có báo giá (quoted/responding), chỉ kiểm quotation.valid_until
                if ($activeQuotation->valid_until !== null && $activeQuotation->valid_until->lte($now)) {
                    throw new BusinessConflictException(__('rfq.expired_cancel'));
                }

                $targetQuotationStatus = $activeQuotation->proposer_side === QuotationSide::Buyer
                    ? QuotationStatus::Withdrawn
                    : QuotationStatus::Rejected;

                $activeQuotation->status = $targetQuotationStatus;
                $activeQuotation->responded_by = $buyer->id;
                $activeQuotation->responded_at = $now;
                $activeQuotation->reject_reason = null;
                $activeQuotation->save();

                $activeQuotationId = $activeQuotation->id;
                $newQuotationStatus = $targetQuotationStatus->value;
            }

            $rfq->status = RfqStatus::Cancelled;
            $rfq->closed_by = $buyer->id;
            $rfq->close_reason = $reason;
            $rfq->closed_at = $now;
            $rfq->save();

            // Không lưu lý do hủy (văn bản tự do) vào audit_logs
            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::RfqCancel,
                entityType: AuditEntityType::Rfq,
                entityId: $rfq->id,
                actorUserId: $buyer->id,
                oldValues: [
                    'status' => $previousStatus,
                    'active_quotation_id' => $activeQuotationId,
                    'active_quotation_status' => $activeQuotationId !== null ? QuotationStatus::Sent->value : null,
                ],
                newValues: [
                    'status' => RfqStatus::Cancelled->value,
                    'active_quotation_id' => $activeQuotationId,
                    'active_quotation_status' => $newQuotationStatus,
                ],
                ipAddress: $ipAddress,
            ));

            return $rfq;
        }, 'rfq.cancel');

        return $this->loadDetailForUser($rfq, $buyer);
    }

    private function parsePositiveIdOrFail(string $rawId): int
    {
        if (preg_match('/^[1-9]\d*$/', $rawId) !== 1) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $validatedId = filter_var($rawId, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($validatedId === false) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return (int) $validatedId;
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
        $rfq = $this->transactionRunner->run(function () use ($buyer, $data, $ipAddress): Rfq {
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
        }, 'rfq.create');

        $loaded = $rfq->load([
            'listing',
            'species',
            'sizeGrade',
            'sellerFarm.area',
            'buyer.traderProfile',
        ]);

        if ($loaded->sellerFarm !== null) {
            NotificationService::sendAfterCommit(
                userId: $loaded->sellerFarm->owner_user_id,
                type: 'rfq.created',
                title: 'Yêu cầu báo giá (RFQ) mới',
                body: sprintf('Bạn nhận được yêu cầu báo giá mới %s từ thương lái.', $loaded->code),
                actionUrl: "/ho-nuoi/rfq/{$loaded->id}",
                meta: ['rfq_id' => $loaded->id, 'code' => $loaded->code],
            );
        }

        return $loaded;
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
