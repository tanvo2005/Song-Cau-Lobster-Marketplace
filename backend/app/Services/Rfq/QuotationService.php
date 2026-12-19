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
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Farm;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\DecimalQuantity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class QuotationService
{
    private const MYSQL_DUPLICATE_KEY_CODE = 1062;

    public function __construct(
        private readonly AuditLogService $auditLogService,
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
        $quotation = DB::transaction(function () use ($farmer, $rfqId, $farmId, $data, $ipAddress): Quotation {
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
                    'quantity_kg' => [__('rfq.quotation_quantity_exceeds_stock', ['available' => $availableQty])],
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
        });

        return $quotation->load('proposer');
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
}
