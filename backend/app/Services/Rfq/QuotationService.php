<?php

declare(strict_types=1);

namespace App\Services\Rfq;

use App\Data\Audit\AuditLogEntry;
use App\Data\Rfq\SubmitQuotationData;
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
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Notification\NotificationService;
use App\Support\DecimalQuantity;
use App\Support\TransactionRunner;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

final class QuotationService
{
    private const MYSQL_DUPLICATE_KEY_CODE = 1062;

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly RfqService $rfqService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    public function submitInitialQuotation(
        User $farmer,
        string $rawRfqId,
        SubmitQuotationData $data,
        ?string $ipAddress = null,
    ): Quotation {
        $rfqId = $this->parsePositiveIdOrFail($rawRfqId);

        // Xác định farm_id của hộ nuôi ngoài transaction (không chạm rfqs/quotations/supply_listings trước khóa).
        $farmId = Farm::withTrashed()
            ->where('owner_user_id', $farmer->id)
            ->value('id');

        if ($farmId === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        /** @var Quotation $quotation */
        $quotation = $this->transactionRunner->run(function () use ($farmer, $rfqId, $farmId, $data, $ipAddress): Quotation {
            // Thứ tự khóa toàn cục: rfqs -> supply_listings; khóa rfqs là truy vấn đầu tiên trong transaction.
            $rfq = Rfq::query()
                ->whereKey($rfqId)
                ->where('seller_farm_id', (int) $farmId)
                ->lockForUpdate()
                ->first();

            if ($rfq === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            $now = now();

            if ($rfq->status !== RfqStatus::Sent) {
                throw new BusinessConflictException(__('rfq.not_awaiting_initial_quotation'));
            }

            if ($rfq->expires_at !== null && $rfq->expires_at->lte($now)) {
                throw new BusinessConflictException(__('rfq.expired'));
            }

            // Khóa supply_listings sau rfqs (đúng thứ tự khóa toàn cục) và kiểm tra Q-S4-5(a) + Q-S4-6.
            $listing = SupplyListing::query()
                ->whereKey($rfq->listing_id)
                ->lockForUpdate()
                ->first();

            $farmActive = Farm::query()
                ->whereKey($rfq->seller_farm_id)
                ->exists();

            if ($listing === null || ! $farmActive || $listing->status !== SupplyListingStatus::Open) {
                throw new BusinessConflictException(__('rfq.listing_not_open'));
            }

            $availableQty = DecimalQuantity::normalize($listing->available_quantity_kg);
            if (DecimalQuantity::compare($data->quantityKg, $availableQty) > 0) {
                throw ValidationException::withMessages([
                    'quantity_kg' => [__('rfq.quotation_quantity_exceeds_stock', [
                        'available' => DecimalQuantity::formatVietnamese($availableQty),
                    ])],
                ]);
            }

            // Q-S4-11 Phương án A (ADR-0006): valid_until độc lập theo quotation_validity_days, không cắt theo rfqs.expires_at.
            $validityDays = max(1, (int) config('rfq.quotation_validity_days', 3));
            $validUntil = $now->copy()->addDays($validityDays);

            $quotation = new Quotation([
                'unit_price' => $data->unitPrice,
                'quantity_kg' => $data->quantityKg,
                'delivery_terms' => $data->deliveryTerms,
                'payment_terms' => $data->paymentTerms,
                'delivery_date' => $data->deliveryDate,
                'note' => $data->note,
            ]);
            $quotation->rfq_id = $rfq->id;
            $quotation->version_no = 1;
            $quotation->proposed_by = $farmer->id;
            $quotation->proposer_side = QuotationSide::Seller;
            $quotation->valid_until = $validUntil;
            $quotation->status = QuotationStatus::Sent;
            $quotation->created_at = $now;

            try {
                $quotation->save();
            } catch (QueryException $exception) {
                if ($this->isUniqueVersionViolation($exception)) {
                    throw new BusinessConflictException(__('rfq.not_awaiting_initial_quotation'), previous: $exception);
                }

                throw $exception;
            }

            $rfq->status = RfqStatus::Quoted;
            $rfq->save();

            // Audit chỉ ghi định danh, số liệu thương mại và trạng thái — không ghi văn bản tự do.
            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::QuotationCreate,
                entityType: AuditEntityType::Quotation,
                entityId: $quotation->id,
                actorUserId: $farmer->id,
                newValues: [
                    'rfq_id' => $rfq->id,
                    'version_no' => $quotation->version_no,
                    'proposer_side' => $quotation->proposer_side->value,
                    'unit_price' => $quotation->unit_price,
                    'quantity_kg' => $quotation->quantity_kg,
                    'valid_until' => $validUntil->toISOString(),
                    'status' => $quotation->status->value,
                ],
                ipAddress: $ipAddress,
            ));

            return $quotation;
        }, 'quotation.create');

        $loaded = $quotation->load('proposer');
        $rfqRow = Rfq::query()->select(['id', 'code', 'buyer_id'])->whereKey($loaded->rfq_id)->first();
        if ($rfqRow instanceof Rfq) {
            NotificationService::sendAfterCommit(
                userId: $rfqRow->buyer_id,
                type: 'quotation.created',
                title: 'Hộ nuôi đã gửi báo giá mới',
                body: sprintf('Yêu cầu báo giá %s vừa nhận báo giá V%d từ hộ nuôi.', $rfqRow->code, $loaded->version_no),
                actionUrl: "/thuong-lai/rfq/{$rfqRow->id}",
                meta: ['rfq_id' => $rfqRow->id, 'quotation_id' => $loaded->id],
            );
        }

        return $loaded;
    }

    public function counterQuotation(
        User $user,
        string $rawQuotationId,
        SubmitQuotationData $data,
        ?string $ipAddress = null,
    ): Quotation {
        $quotationId = $this->parsePositiveIdOrFail($rawQuotationId);

        // Chỉ đọc cột bất biến rfq_id ngoài khóa để biết dòng rfqs nào cần khóa mutex đầu tiên;
        // mọi trạng thái, version_no và hạn đều sẽ được đọc lại dưới khóa.
        $rfqId = Quotation::query()
            ->whereKey($quotationId)
            ->value('rfq_id');

        if ($rfqId === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $user->loadMissing('role');
        $isTrader = $user->hasRole(RoleCode::Trader);
        $callerSide = $isTrader ? QuotationSide::Buyer : QuotationSide::Seller;

        $farmId = null;
        if (! $isTrader) {
            $farmId = Farm::withTrashed()
                ->where('owner_user_id', $user->id)
                ->value('id');

            if ($farmId === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }
        }

        /** @var Quotation $newQuotation */
        $newQuotation = $this->transactionRunner->run(function () use ($user, $isTrader, $callerSide, $farmId, $rfqId, $quotationId, $data, $ipAddress): Quotation {
            // Thứ tự khóa toàn cục (ADR-0006 §15, CONVENTIONS.md §2.3):
            // 1) rfqs (PK, mutex cho mọi thao tác trên cùng RFQ)
            // 2) supply_listings (PK)
            // 3) quotations (chỉ theo PK, cấm range scan ORDER BY ... FOR UPDATE để không sinh supremum gap lock)
            $rfqQuery = Rfq::query()->whereKey((int) $rfqId);
            if ($isTrader) {
                $rfqQuery->where('buyer_id', $user->id);
            } else {
                $rfqQuery->where('seller_farm_id', (int) $farmId);
            }

            $rfq = $rfqQuery->lockForUpdate()->first();
            if ($rfq === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            $now = now();

            // Thứ tự kiểm tra lỗi bắt buộc (i -> viii):
            // (i) RFQ không còn thương lượng
            if ($rfq->status !== RfqStatus::Quoted && $rfq->status !== RfqStatus::Responding) {
                throw new BusinessConflictException(__('rfq.not_in_negotiation'));
            }

            // Khóa supply_listings theo PK ngay sau rfqs để tuân thủ tuyệt đối thứ tự khóa toàn cục
            // (rfqs -> supply_listings -> quotations PK); chưa ném lỗi (vi) tại đây để giữ nguyên
            // thứ tự ưu tiên báo lỗi (ii)..(v) trước (vi)..(viii).
            $listing = SupplyListing::query()
                ->whereKey($rfq->listing_id)
                ->lockForUpdate()
                ->first();

            // Khóa bản ghi quotation mục tiêu duy nhất theo khóa chính (không dùng ORDER BY ... FOR UPDATE).
            $target = Quotation::query()
                ->whereKey($quotationId)
                ->where('rfq_id', $rfq->id)
                ->lockForUpdate()
                ->first();

            if ($target === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            // (ii) Bất biến máy trạng thái: chỉ phiên bản mới nhất mới ở trạng thái sent (Q-S4-16)
            if ($target->status !== QuotationStatus::Sent) {
                throw new BusinessConflictException(__('rfq.quotation_outdated'));
            }

            // (iii) Sai lượt (bên vừa gửi không được tự counter bản của mình)
            $expectedRfqStatus = $callerSide === QuotationSide::Buyer ? RfqStatus::Quoted : RfqStatus::Responding;
            if ($target->proposer_side === $callerSide || $rfq->status !== $expectedRfqStatus) {
                throw new BusinessConflictException(__('rfq.not_your_turn'));
            }

            // (iv) Hết hạn theo RÀNG BUỘC Q-S4-11 (chỉ kiểm quotation.valid_until, KHÔNG kiểm rfqs.expires_at)
            if ($target->valid_until !== null && $target->valid_until->lte($now)) {
                throw new BusinessConflictException(__('rfq.quotation_expired'));
            }

            // (v) Đạt số vòng tối đa (Q-S4-3; bên nhận vẫn được confirm/reject, chỉ chặn counter)
            $maxVersions = max(1, (int) config('rfq.max_quotation_versions', 10));
            if ($target->version_no >= $maxVersions) {
                throw new BusinessConflictException(__('rfq.max_quotation_versions_reached', ['max' => $maxVersions]));
            }

            // (vi) Kiểm tra Q-S4-5(b) trên supply_listings đã khóa và trạng thái farm
            $farmActive = Farm::query()
                ->whereKey($rfq->seller_farm_id)
                ->exists();

            if (
                $listing === null
                || ! $farmActive
                || $listing->status === SupplyListingStatus::Hidden
                || $listing->status === SupplyListingStatus::Closed
            ) {
                throw new BusinessConflictException(__('rfq.listing_unavailable_for_negotiation'));
            }

            // (vii) Kiểm tra tồn kho hiện tại (Q-S4-6)
            $availableQty = DecimalQuantity::normalize($listing->available_quantity_kg);
            if (DecimalQuantity::compare($data->quantityKg, $availableQty) > 0) {
                throw ValidationException::withMessages([
                    'quantity_kg' => [__('rfq.quotation_quantity_exceeds_stock', [
                        'available' => DecimalQuantity::formatVietnamese($availableQty),
                    ])],
                ]);
            }

            // (viii) Chặn đề xuất lại giống hệt phiên bản hiện tại trên 5 trường thương mại (Q-S4-12, bỏ qua note)
            if ($this->isIdenticalCommercialProposal($target, $data)) {
                throw ValidationException::withMessages([
                    'proposal' => [__('rfq.identical_counter_proposal')],
                ]);
            }

            $previousUnitPrice = $target->unit_price;
            $previousQuantityKg = DecimalQuantity::normalize($target->quantity_kg);
            $previousVersionNo = $target->version_no;

            $target->status = QuotationStatus::Countered;
            $target->responded_by = $user->id;
            $target->responded_at = $now;
            $target->save();

            // Q-S4-11 Phương án A: valid_until độc lập theo quotation_validity_days
            $validityDays = max(1, (int) config('rfq.quotation_validity_days', 3));
            $validUntil = $now->copy()->addDays($validityDays);

            $newQuotation = new Quotation([
                'unit_price' => $data->unitPrice,
                'quantity_kg' => $data->quantityKg,
                'delivery_terms' => $data->deliveryTerms,
                'payment_terms' => $data->paymentTerms,
                'delivery_date' => $data->deliveryDate,
                'note' => $data->note,
            ]);
            $newQuotation->rfq_id = $rfq->id;
            $newQuotation->version_no = $target->version_no + 1;
            $newQuotation->proposed_by = $user->id;
            $newQuotation->proposer_side = $callerSide;
            $newQuotation->valid_until = $validUntil;
            $newQuotation->status = QuotationStatus::Sent;
            $newQuotation->created_at = $now;

            try {
                $newQuotation->save();
            } catch (QueryException $exception) {
                if ($this->isUniqueVersionViolation($exception)) {
                    throw new BusinessConflictException(__('rfq.quotation_outdated'), previous: $exception);
                }

                throw $exception;
            }

            $rfq->status = $callerSide === QuotationSide::Buyer
                ? RfqStatus::Responding
                : RfqStatus::Quoted;
            $rfq->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::QuotationCounter,
                entityType: AuditEntityType::Quotation,
                entityId: $newQuotation->id,
                actorUserId: $user->id,
                oldValues: [
                    'previous_quotation_id' => $target->id,
                    'previous_version_no' => $previousVersionNo,
                    'unit_price' => $previousUnitPrice,
                    'quantity_kg' => $previousQuantityKg,
                ],
                newValues: [
                    'rfq_id' => $rfq->id,
                    'version_no' => $newQuotation->version_no,
                    'proposer_side' => $newQuotation->proposer_side->value,
                    'unit_price' => $newQuotation->unit_price,
                    'quantity_kg' => $newQuotation->quantity_kg,
                    'valid_until' => $validUntil->toISOString(),
                    'status' => $newQuotation->status->value,
                ],
                ipAddress: $ipAddress,
            ));

            return $newQuotation;
        }, 'quotation.counter');

        return $newQuotation->load('proposer');
    }

    /**
     * Bên nhận từ chối phiên bản báo giá hiện hành (Q-S4-3, Q-S4-5(c), Q-S4-11, Q-S4-16).
     * Chỉ khóa rfqs PK -> quotations PK (không khóa supply_listings).
     * Ghi lý do từ chối vào CẢ quotations.reject_reason và rfqs.close_reason trong cùng transaction.
     */
    public function rejectQuotation(
        User $user,
        string $rawQuotationId,
        string $reason,
        ?string $ipAddress = null,
    ): Rfq {
        $quotationId = $this->parsePositiveIdOrFail($rawQuotationId);

        // Chỉ đọc cột bất biến rfq_id ngoài transaction để biết dòng rfqs cần khóa mutex đầu tiên
        $rfqId = Quotation::query()
            ->whereKey($quotationId)
            ->value('rfq_id');

        if ($rfqId === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $user->loadMissing('role');
        $isTrader = $user->hasRole(RoleCode::Trader);
        $callerSide = $isTrader ? QuotationSide::Buyer : QuotationSide::Seller;

        $farmId = null;
        if (! $isTrader) {
            $farmId = Farm::withTrashed()
                ->where('owner_user_id', $user->id)
                ->value('id');

            if ($farmId === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }
        }

        /** @var Rfq $rfq */
        $rfq = $this->transactionRunner->run(function () use ($user, $isTrader, $callerSide, $farmId, $rfqId, $quotationId, $reason, $ipAddress): Rfq {
            // Luật khóa ADR-0006 §15: rfqs PK -> quotations PK (không khóa supply_listings theo Q-S4-5(c))
            $rfqQuery = Rfq::query()->whereKey((int) $rfqId);
            if ($isTrader) {
                $rfqQuery->where('buyer_id', $user->id);
            } else {
                $rfqQuery->where('seller_farm_id', (int) $farmId);
            }

            $rfq = $rfqQuery->lockForUpdate()->first();
            if ($rfq === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            $now = now();

            // Thứ tự kiểm tra 409 cố định:
            // (i) RFQ không còn thương lượng
            if ($rfq->status !== RfqStatus::Quoted && $rfq->status !== RfqStatus::Responding) {
                throw new BusinessConflictException(__('rfq.not_in_negotiation'));
            }

            $target = Quotation::query()
                ->whereKey($quotationId)
                ->where('rfq_id', $rfq->id)
                ->lockForUpdate()
                ->first();

            if ($target === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            // (ii) Bất biến máy trạng thái: chỉ phiên bản mới nhất mới ở trạng thái sent (Q-S4-16)
            if ($target->status !== QuotationStatus::Sent) {
                throw new BusinessConflictException(__('rfq.quotation_outdated'));
            }

            // (iii) Sai lượt (bên gửi không được tự từ chối phiên bản của mình)
            $expectedRfqStatus = $callerSide === QuotationSide::Buyer ? RfqStatus::Quoted : RfqStatus::Responding;
            if ($target->proposer_side === $callerSide || $rfq->status !== $expectedRfqStatus) {
                throw new BusinessConflictException(__('rfq.not_your_turn'));
            }

            // (iv) Quá hạn theo RÀNG BUỘC Q-S4-11 (chỉ kiểm quotation.valid_until, KHÔNG kiểm rfqs.expires_at)
            if ($target->valid_until !== null && $target->valid_until->lte($now)) {
                throw new BusinessConflictException(__('rfq.quotation_expired_reject'));
            }

            $previousRfqStatus = $rfq->status->value;

            $target->status = QuotationStatus::Rejected;
            $target->responded_by = $user->id;
            $target->responded_at = $now;
            $target->reject_reason = $reason;
            $target->save();

            $rfq->status = RfqStatus::Rejected;
            $rfq->closed_by = $user->id;
            $rfq->close_reason = $reason;
            $rfq->closed_at = $now;
            $rfq->save();

            // Không lưu lý do (văn bản tự do) vào audit_logs
            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::QuotationReject,
                entityType: AuditEntityType::Quotation,
                entityId: $target->id,
                actorUserId: $user->id,
                oldValues: [
                    'status' => QuotationStatus::Sent->value,
                    'rfq_status' => $previousRfqStatus,
                ],
                newValues: [
                    'rfq_id' => $rfq->id,
                    'version_no' => $target->version_no,
                    'proposer_side' => $target->proposer_side->value,
                    'status' => QuotationStatus::Rejected->value,
                    'rfq_status' => RfqStatus::Rejected->value,
                ],
                ipAddress: $ipAddress,
            ));

            return $rfq;
        }, 'quotation.reject');

        return $this->rfqService->loadDetailForUser($rfq, $user);
    }

    /**
     * Bên nhận chấp nhận phiên bản báo giá hiện hành để chốt thỏa thuận thương lượng (S4-06a, US18, FR32, BR09, Q1, Q2).
     * Thứ tự khóa toàn cục ADR-0006 §15: rfqs PK -> supply_listings PK -> quotations PK.
     * Chỉ kiểm tra tồn kho (Q1a), KHÔNG trừ tồn kho và KHÔNG tạo đơn hàng (để Sprint 5).
     */
    public function confirmQuotation(
        User $user,
        string $rawQuotationId,
        ?string $ipAddress = null,
    ): Rfq {
        $quotationId = $this->parsePositiveIdOrFail($rawQuotationId);

        // Chỉ đọc cột bất biến rfq_id ngoài transaction để biết dòng rfqs cần khóa mutex đầu tiên
        $rfqId = Quotation::query()
            ->whereKey($quotationId)
            ->value('rfq_id');

        if ($rfqId === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $user->loadMissing('role');
        $isTrader = $user->hasRole(RoleCode::Trader);
        $callerSide = $isTrader ? QuotationSide::Buyer : QuotationSide::Seller;

        $farmId = null;
        if (! $isTrader) {
            $farmId = Farm::withTrashed()
                ->where('owner_user_id', $user->id)
                ->value('id');

            if ($farmId === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }
        }

        /** @var Rfq $rfq */
        $rfq = $this->transactionRunner->run(function () use ($user, $isTrader, $callerSide, $farmId, $rfqId, $quotationId, $ipAddress): Rfq {
            // 1) Khóa dòng rfqs theo PK (mutex)
            $rfqQuery = Rfq::query()->whereKey((int) $rfqId);
            if ($isTrader) {
                $rfqQuery->where('buyer_id', $user->id);
            } else {
                $rfqQuery->where('seller_farm_id', (int) $farmId);
            }

            $rfq = $rfqQuery->lockForUpdate()->first();
            if ($rfq === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            $now = now();

            // (i) RFQ không còn thương lượng
            if ($rfq->status !== RfqStatus::Quoted && $rfq->status !== RfqStatus::Responding) {
                throw new BusinessConflictException(__('rfq.not_in_negotiation'));
            }

            // 2) Khóa supply_listings theo PK đúng thứ tự khóa toàn cục (chưa ném lỗi v/vi để bảo toàn thứ tự ii..iv)
            $listing = SupplyListing::query()
                ->whereKey($rfq->listing_id)
                ->lockForUpdate()
                ->first();

            // 3) Khóa bản ghi quotation mục tiêu duy nhất theo khóa chính
            $target = Quotation::query()
                ->whereKey($quotationId)
                ->where('rfq_id', $rfq->id)
                ->lockForUpdate()
                ->first();

            if ($target === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            // (ii) Bất biến máy trạng thái: chỉ phiên bản mới nhất mới ở trạng thái sent (Q-S4-16)
            if ($target->status !== QuotationStatus::Sent) {
                throw new BusinessConflictException(__('rfq.quotation_outdated'));
            }

            // (iii) Sai lượt / bên gửi không được tự chấp nhận bản của mình (Q2, BR09)
            $expectedRfqStatus = $callerSide === QuotationSide::Buyer ? RfqStatus::Quoted : RfqStatus::Responding;
            if ($target->proposer_side === $callerSide || $rfq->status !== $expectedRfqStatus) {
                throw new BusinessConflictException(__('rfq.not_your_turn'));
            }

            // (iv) Quá hạn hiệu lực theo RÀNG BUỘC Q-S4-11 (chỉ kiểm quotation.valid_until, KHÔNG kiểm rfqs.expires_at)
            if ($target->valid_until !== null && $target->valid_until->lte($now)) {
                throw new BusinessConflictException(__('rfq.quotation_expired_confirm'));
            }

            // (v) Tin đăng không khả dụng theo Q-S4-5(b) (chỉ chặn hidden/closed/xóa mềm tin hoặc hộ)
            $farmActive = Farm::query()
                ->whereKey($rfq->seller_farm_id)
                ->exists();

            if (
                $listing === null
                || ! $farmActive
                || $listing->status === SupplyListingStatus::Hidden
                || $listing->status === SupplyListingStatus::Closed
            ) {
                throw new BusinessConflictException(__('rfq.listing_unavailable_for_confirm'));
            }

            // (vi) Kiểm tra tồn kho hiện tại theo Q1(a) — chỉ kiểm tra, KHÔNG trừ tồn kho
            $targetQty = DecimalQuantity::normalize($target->quantity_kg);
            $availableQty = DecimalQuantity::normalize($listing->available_quantity_kg);
            if (DecimalQuantity::compare($targetQty, $availableQty) > 0) {
                throw new BusinessConflictException(
                    __('rfq.insufficient_stock_for_confirm', [
                        'available' => DecimalQuantity::formatVietnamese($availableQty),
                    ])
                );
            }

            $previousRfqStatus = $rfq->status->value;

            $target->status = QuotationStatus::Accepted;
            $target->responded_by = $user->id;
            $target->responded_at = $now;
            $target->reject_reason = null;

            try {
                $target->save();
            } catch (QueryException $exception) {
                if ($this->isUniqueAcceptedViolation($exception)) {
                    throw new BusinessConflictException(__('rfq.quotation_outdated'), previous: $exception);
                }

                throw $exception;
            }

            // Không đặt closed_by/close_reason/closed_at khi accepted (ADR-0006 §17)
            $rfq->status = RfqStatus::Accepted;
            $rfq->save();

            // Audit quotation.confirm ghi đủ 2 user_id (proposed_by & responded_by) + rfq_status cũ/mới; không lưu văn bản tự do
            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::QuotationConfirm,
                entityType: AuditEntityType::Quotation,
                entityId: $target->id,
                actorUserId: $user->id,
                oldValues: [
                    'status' => QuotationStatus::Sent->value,
                    'rfq_status' => $previousRfqStatus,
                ],
                newValues: [
                    'rfq_id' => $rfq->id,
                    'quotation_id' => $target->id,
                    'version_no' => $target->version_no,
                    'proposed_by' => $target->proposed_by,
                    'responded_by' => $user->id,
                    'unit_price' => $target->unit_price,
                    'quantity_kg' => $targetQty,
                    'status' => QuotationStatus::Accepted->value,
                    'rfq_status' => RfqStatus::Accepted->value,
                ],
                ipAddress: $ipAddress,
            ));

            return $rfq;
        }, 'quotation.confirm');

        return $this->rfqService->loadDetailForUser($rfq, $user);
    }

    private function isIdenticalCommercialProposal(Quotation $previous, SubmitQuotationData $candidate): bool
    {
        $prevDeliveryTerms = $this->normalizeOptionalText($previous->delivery_terms);
        $prevPaymentTerms = $this->normalizeOptionalText($previous->payment_terms);
        $prevDeliveryDate = $previous->delivery_date?->format('Y-m-d');

        return $previous->unit_price === $candidate->unitPrice
            && DecimalQuantity::compare(DecimalQuantity::normalize($previous->quantity_kg), $candidate->quantityKg) === 0
            && $prevDeliveryTerms === $this->normalizeOptionalText($candidate->deliveryTerms)
            && $prevPaymentTerms === $this->normalizeOptionalText($candidate->paymentTerms)
            && $prevDeliveryDate === $candidate->deliveryDate;
    }

    private function normalizeOptionalText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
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

    private function isUniqueVersionViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : null;
        $message = strtolower($exception->getMessage());

        return $sqlState === '23000'
            && $driverCode === self::MYSQL_DUPLICATE_KEY_CODE
            && (str_contains($message, 'uq_quote_version') || str_contains($message, 'version_no'));
    }

    private function isUniqueAcceptedViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : null;
        $message = strtolower($exception->getMessage());

        return $sqlState === '23000'
            && $driverCode === self::MYSQL_DUPLICATE_KEY_CODE
            && (str_contains($message, 'uq_quote_one_accepted') || str_contains($message, 'accepted_rfq_id'));
    }
}
