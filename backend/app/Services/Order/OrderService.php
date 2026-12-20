<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Data\Audit\AuditLogEntry;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\OrderEventDimension;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleCode;
use App\Enums\SettlementStatus;
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Farm;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\DecimalQuantity;
use App\Support\TransactionRunner;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

final class OrderService
{
    private const MAX_CODE_GENERATION_ATTEMPTS = 5;

    private const CODE_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    private const CODE_SUFFIX_LENGTH = 6;

    private const MYSQL_DUPLICATE_KEY_CODE = 1062;

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    /**
     * Tạo đơn hàng từ thỏa thuận đã chốt (S5-01, ADR-0007).
     *
     * Thứ tự khóa PK toàn cục (ADR-0006 §15, ADR-0007 §2.5):
     *   1. rfqs PK (FOR UPDATE)
     *   2. supply_listings PK (FOR UPDATE)
     *   3. quotations PK (FOR UPDATE)
     */
    public function createFromRfq(User $actor, int $rfqId, ?string $ipAddress = null): Order
    {
        $sellerFarmId = null;
        if ($actor->hasRole(RoleCode::Farmer)) {
            $sellerFarmId = Farm::query()
                ->where('owner_user_id', $actor->id)
                ->value('id');

            if ($sellerFarmId === null) {
                throw new ResourceNotFoundException;
            }
        }

        /** @var Order $created */
        $created = $this->transactionRunner->run(function () use ($actor, $rfqId, $sellerFarmId, $ipAddress): Order {
            // 1. Khóa dòng rfqs theo PK trước tiên (mutex RFQ)
            $rfq = Rfq::query()
                ->whereKey($rfqId)
                ->lockForUpdate()
                ->first();

            if (! $rfq instanceof Rfq || ! $this->actorOwnsRfq($actor, $rfq, $sellerFarmId)) {
                throw new ResourceNotFoundException;
            }

            if ($rfq->status !== RfqStatus::Accepted) {
                throw new BusinessConflictException((string) __('order.rfq_not_accepted'));
            }

            // Đọc thường ID báo giá accepted dưới mutex rfqs PK (trước khi khóa PK quotations sau supply_listings)
            $acceptedQuotationId = Quotation::query()
                ->where('rfq_id', $rfq->id)
                ->where('status', QuotationStatus::Accepted->value)
                ->value('id');

            if ($acceptedQuotationId === null) {
                throw new BusinessConflictException((string) __('order.rfq_not_accepted'));
            }

            // 2. Khóa dòng supply_listings theo PK
            $listing = SupplyListing::withTrashed()
                ->whereKey($rfq->listing_id)
                ->lockForUpdate()
                ->first();

            if (! $listing instanceof SupplyListing || $listing->trashed()) {
                throw new BusinessConflictException((string) __('order.listing_unavailable'));
            }

            $farm = Farm::withTrashed()->find($rfq->seller_farm_id);
            if (! $farm instanceof Farm || $farm->trashed()) {
                throw new BusinessConflictException((string) __('order.listing_unavailable'));
            }

            if (in_array($listing->status, [SupplyListingStatus::Hidden, SupplyListingStatus::Closed], true)) {
                throw new BusinessConflictException((string) __('order.listing_unavailable'));
            }

            // 3. Khóa dòng quotations theo PK
            $quotation = Quotation::query()
                ->whereKey($acceptedQuotationId)
                ->where('rfq_id', $rfq->id)
                ->lockForUpdate()
                ->first();

            if (! $quotation instanceof Quotation || $quotation->status !== QuotationStatus::Accepted) {
                throw new BusinessConflictException((string) __('order.rfq_not_accepted'));
            }

            // Chặn tạo đơn trùng (kết hợp chốt chặn DB uq_orders_quotation)
            $alreadyExists = Order::query()
                ->where('quotation_id', $quotation->id)
                ->exists();

            if ($alreadyExists) {
                throw new BusinessConflictException((string) __('order.already_created'));
            }

            // Kiểm tra và trừ tồn kho theo Q1 (ADR-0006 §21: thiếu hàng trả 409, giữ nguyên RFQ accepted)
            $availableKg = DecimalQuantity::normalize($listing->available_quantity_kg);
            $agreedKg = DecimalQuantity::normalize($quotation->quantity_kg);

            if (DecimalQuantity::compare($availableKg, $agreedKg) < 0) {
                throw new BusinessConflictException((string) __('order.insufficient_stock', [
                    'available' => $availableKg,
                ]));
            }

            $remainingKg = DecimalQuantity::subtract($availableKg, $agreedKg);
            $listing->available_quantity_kg = $remainingKg;
            if (DecimalQuantity::isZero($remainingKg) && $listing->status === SupplyListingStatus::Open) {
                $listing->status = SupplyListingStatus::SoldOut;
            }
            $listing->save();

            $now = Carbon::now();
            $order = $this->persistOrderWithUniqueCode(
                rfq: $rfq,
                quotation: $quotation,
                farm: $farm,
                agreedKg: $agreedKg,
                now: $now,
            );

            $this->recordOrderEvent(
                order: $order,
                dimension: OrderEventDimension::Order,
                eventType: 'order.created',
                fromStatus: null,
                toStatus: OrderStatus::PendingConfirmation->value,
                actorUserId: $actor->id,
                payload: [
                    'rfq_id' => $rfq->id,
                    'quotation_id' => $quotation->id,
                    'agreed_quantity_kg' => $agreedKg,
                    'agreed_unit_price' => $quotation->unit_price,
                    'listing_remaining_kg' => $remainingKg,
                ],
                note: null,
            );

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::OrderCreate,
                entityType: AuditEntityType::Order,
                entityId: $order->id,
                actorUserId: $actor->id,
                oldValues: null,
                newValues: [
                    'code' => $order->code,
                    'rfq_id' => $rfq->id,
                    'quotation_id' => $quotation->id,
                    'order_status' => $order->order_status->value,
                ],
                ipAddress: $ipAddress,
            ));

            return $order;
        }, 'order.create');

        return $created->load([
            'rfq:id,code',
            'listing.area',
            'species',
            'sizeGrade',
            'sellerFarm',
            'buyer.traderProfile',
        ]);
    }

    private function actorOwnsRfq(User $actor, Rfq $rfq, ?int $sellerFarmId): bool
    {
        if ($actor->hasRole(RoleCode::Trader)) {
            return $rfq->buyer_id === $actor->id;
        }

        if ($actor->hasRole(RoleCode::Farmer)) {
            return $sellerFarmId !== null && $rfq->seller_farm_id === $sellerFarmId;
        }

        return false;
    }

    private function persistOrderWithUniqueCode(
        Rfq $rfq,
        Quotation $quotation,
        Farm $farm,
        string $agreedKg,
        Carbon $now,
    ): Order {
        $datePart = $now->format('Ymd');

        for ($attempt = 1; $attempt <= self::MAX_CODE_GENERATION_ATTEMPTS; $attempt++) {
            $order = new Order;
            $order->code = 'ORD-'.$datePart.'-'.$this->randomCodeSuffix();
            $order->rfq_id = $rfq->id;
            $order->quotation_id = $quotation->id;
            $order->listing_id = $rfq->listing_id;
            $order->buyer_id = $rfq->buyer_id;
            $order->seller_farm_id = $rfq->seller_farm_id;
            $order->seller_user_id = $farm->owner_user_id;
            $order->species_id = $rfq->species_id;
            $order->size_grade_id = $rfq->size_grade_id;
            $order->agreed_quantity_kg = $agreedKg;
            $order->agreed_unit_price = $quotation->unit_price;
            $order->delivery_terms = $quotation->delivery_terms;
            $order->payment_terms = $quotation->payment_terms;
            $order->expected_delivery_date = $quotation->delivery_date;
            $order->order_status = OrderStatus::PendingConfirmation;
            $order->payment_status = PaymentStatus::Unpaid;
            $order->settlement_status = SettlementStatus::NotStarted;
            $order->row_version = 1;

            try {
                $order->save();

                return $order;
            } catch (QueryException $exception) {
                $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : 0;
                $message = $exception->getMessage();

                if ($driverCode === self::MYSQL_DUPLICATE_KEY_CODE && str_contains($message, 'uq_orders_quotation')) {
                    throw new BusinessConflictException((string) __('order.already_created'));
                }

                if ($driverCode === self::MYSQL_DUPLICATE_KEY_CODE && str_contains($message, 'uq_orders_code') && $attempt < self::MAX_CODE_GENERATION_ATTEMPTS) {
                    continue;
                }

                throw $exception;
            }
        }

        throw new BusinessConflictException((string) __('order.already_created'));
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function recordOrderEvent(
        Order $order,
        OrderEventDimension $dimension,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        ?int $actorUserId,
        ?array $payload = null,
        ?string $note = null,
    ): OrderEvent {
        $event = new OrderEvent;
        $event->order_id = $order->id;
        $event->dimension = $dimension;
        $event->event_type = $eventType;
        $event->from_status = $fromStatus;
        $event->to_status = $toStatus;
        $event->actor_user_id = $actorUserId;
        $event->payload = $payload;
        $event->note = $note;
        $event->save();

        return $event;
    }

    private function randomCodeSuffix(): string
    {
        $maxIndex = strlen(self::CODE_ALPHABET) - 1;
        $result = '';
        for ($i = 0; $i < self::CODE_SUFFIX_LENGTH; $i++) {
            $result .= self::CODE_ALPHABET[random_int(0, $maxIndex)];
        }

        return $result;
    }
}
