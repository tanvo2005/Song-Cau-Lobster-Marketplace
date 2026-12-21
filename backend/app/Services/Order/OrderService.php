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
use App\Services\Notification\NotificationService;
use App\Support\DecimalQuantity;
use App\Support\TransactionRunner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;

final class OrderService
{
    private const MAX_CODE_GENERATION_ATTEMPTS = 5;

    private const CODE_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    private const CODE_SUFFIX_LENGTH = 6;

    private const MYSQL_DUPLICATE_KEY_CODE = 1062;

    /**
     * @var list<string>
     */
    public const DETAIL_RELATIONS = [
        'rfq:id,code',
        'listing.area',
        'species',
        'sizeGrade',
        'sellerFarm',
        'buyer.traderProfile',
        'settlement.recorder:id,full_name',
        'settlement.confirmations.user:id,full_name',
    ];

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    /**
     * @param  array{order_status: ?string, payment_status: ?string, settlement_status: ?string, per_page: int}  $filters
     * @return LengthAwarePaginator<int, Order>
     */
    public function listForUser(User $user, array $filters): LengthAwarePaginator
    {
        $query = $this->scopedReadQueryForUser($user);

        if ($query === null) {
            return new LengthAwarePaginator(
                items: [],
                total: 0,
                perPage: $filters['per_page'],
                currentPage: Paginator::resolveCurrentPage(),
                options: ['path' => Paginator::resolveCurrentPath()],
            );
        }

        if ($filters['order_status'] !== null) {
            $query->where('order_status', $filters['order_status']);
        }
        if ($filters['payment_status'] !== null) {
            $query->where('payment_status', $filters['payment_status']);
        }
        if ($filters['settlement_status'] !== null) {
            $query->where('settlement_status', $filters['settlement_status']);
        }

        return $query
            ->with(self::DETAIL_RELATIONS)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page']);
    }

    public function findForUserOrFail(User $user, string $rawOrderId): Order
    {
        $orderId = $this->parsePositiveIdOrFail($rawOrderId);
        $query = $this->scopedReadQueryForUser($user);

        if ($query === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $order = $query
            ->with(self::DETAIL_RELATIONS)
            ->whereKey($orderId)
            ->first();

        if (! $order instanceof Order) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return $order;
    }

    /**
     * @return Collection<int, OrderEvent>
     */
    public function listEvents(User $user, string $rawOrderId, ?string $dimension = null): Collection
    {
        $order = $this->findForUserOrFail($user, $rawOrderId);
        $query = $order->events()->with('actor:id,full_name');

        if ($dimension !== null && in_array($dimension, ['order', 'payment', 'settlement'], true)) {
            $query->where('dimension', $dimension);
        }

        return $query->get();
    }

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
        $sellerFarmId = $this->resolveFarmerFarmIdOrFail($actor);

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

            $alreadyExists = Order::query()
                ->where('quotation_id', $quotation->id)
                ->exists();

            if ($alreadyExists) {
                throw new BusinessConflictException((string) __('order.already_created'));
            }

            $availableKg = DecimalQuantity::normalize($listing->available_quantity_kg);
            $agreedKg = DecimalQuantity::normalize($quotation->quantity_kg);

            if (DecimalQuantity::compare($availableKg, $agreedKg) < 0) {
                throw new BusinessConflictException((string) __('order.insufficient_stock', [
                    'available' => DecimalQuantity::formatVietnamese($availableKg),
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

        $recipientId = $actor->id === $created->buyer_id ? $created->seller_user_id : $created->buyer_id;
        $targetPath = $recipientId === $created->buyer_id ? "/thuong-lai/don-hang/{$created->id}" : "/ho-nuoi/don-hang/{$created->id}";
        NotificationService::sendAfterCommit(
            userId: $recipientId,
            type: 'order.created',
            title: 'Đơn hàng mới được khởi tạo',
            body: sprintf('Đơn hàng %s vừa được tạo từ thỏa thuận đã chốt.', $created->code),
            actionUrl: $targetPath,
            meta: ['order_id' => $created->id, 'code' => $created->code],
        );

        return $created->load(self::DETAIL_RELATIONS);
    }

    public function confirmOrder(User $actor, string $rawOrderId, ?string $ipAddress = null): Order
    {
        return $this->transitionOrderStatus(
            actor: $actor,
            rawOrderId: $rawOrderId,
            expectedFrom: OrderStatus::PendingConfirmation,
            targetTo: OrderStatus::Confirmed,
            eventType: 'order.confirmed',
            auditAction: AuditAction::OrderConfirm,
            operation: 'order.confirm',
            ipAddress: $ipAddress,
        );
    }

    public function startOrder(User $actor, string $rawOrderId, ?string $ipAddress = null): Order
    {
        return $this->transitionOrderStatus(
            actor: $actor,
            rawOrderId: $rawOrderId,
            expectedFrom: OrderStatus::Confirmed,
            targetTo: OrderStatus::InProgress,
            eventType: 'order.started',
            auditAction: AuditAction::OrderStart,
            operation: 'order.start',
            ipAddress: $ipAddress,
        );
    }

    public function deliverOrder(User $actor, string $rawOrderId, ?string $ipAddress = null): Order
    {
        return $this->transitionOrderStatus(
            actor: $actor,
            rawOrderId: $rawOrderId,
            expectedFrom: OrderStatus::InProgress,
            targetTo: OrderStatus::Delivered,
            eventType: 'order.delivered',
            auditAction: AuditAction::OrderDeliver,
            operation: 'order.deliver',
            ipAddress: $ipAddress,
        );
    }

    public function completeOrder(User $actor, string $rawOrderId, ?string $ipAddress = null): Order
    {
        return $this->transitionOrderStatus(
            actor: $actor,
            rawOrderId: $rawOrderId,
            expectedFrom: OrderStatus::Delivered,
            targetTo: OrderStatus::Completed,
            eventType: 'order.completed',
            auditAction: AuditAction::OrderComplete,
            operation: 'order.complete',
            ipAddress: $ipAddress,
            requireSettlementConfirmed: true,
        );
    }

    /**
     * Hủy đơn trước trạng thái delivered (S5-02, ADR-0007):
     * Khóa PK: orders PK -> supply_listings PK, hoàn lại agreed_quantity_kg.
     */
    public function cancelOrder(User $actor, string $rawOrderId, string $reason, ?string $ipAddress = null): Order
    {
        $orderId = $this->parsePositiveIdOrFail($rawOrderId);
        $sellerFarmId = $this->resolveFarmerFarmIdOrFail($actor);

        /** @var Order $updated */
        $updated = $this->transactionRunner->run(function () use ($actor, $orderId, $sellerFarmId, $reason, $ipAddress): Order {
            // 1. Khóa orders PK
            $order = $this->lockOwnedOrderOrFail($actor, $orderId, $sellerFarmId);

            if (! $order->order_status->isCancellable()) {
                throw new BusinessConflictException((string) __('order.cannot_cancel_after_delivery'));
            }

            $fromStatus = $order->order_status->value;
            $penaltyFree = $order->order_status === OrderStatus::PendingConfirmation;

            // 2. Khóa supply_listings PK để hoàn tồn kho (Q1)
            $listing = SupplyListing::withTrashed()
                ->whereKey($order->listing_id)
                ->lockForUpdate()
                ->first();

            $restoredKg = null;
            if ($listing instanceof SupplyListing) {
                $newAvailable = DecimalQuantity::add(
                    DecimalQuantity::normalize($listing->available_quantity_kg),
                    DecimalQuantity::normalize($order->agreed_quantity_kg),
                );
                $listing->available_quantity_kg = $newAvailable;
                if (! $listing->trashed() && $listing->status === SupplyListingStatus::SoldOut) {
                    $listing->status = SupplyListingStatus::Open;
                }
                $listing->save();
                $restoredKg = $newAvailable;
            }

            $order->order_status = OrderStatus::Cancelled;
            $order->cancelled_by = $actor->id;
            $order->cancel_reason = $reason;
            $order->cancelled_at = Carbon::now();
            $order->row_version = $order->row_version + 1;
            $order->save();

            $this->recordOrderEvent(
                order: $order,
                dimension: OrderEventDimension::Order,
                eventType: 'order.cancelled',
                fromStatus: $fromStatus,
                toStatus: OrderStatus::Cancelled->value,
                actorUserId: $actor->id,
                payload: [
                    'penalty_free' => $penaltyFree,
                    'restored_quantity_kg' => DecimalQuantity::normalize($order->agreed_quantity_kg),
                    'listing_available_after_kg' => $restoredKg,
                ],
                note: $reason,
            );

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::OrderCancel,
                entityType: AuditEntityType::Order,
                entityId: $order->id,
                actorUserId: $actor->id,
                oldValues: ['order_status' => $fromStatus],
                newValues: ['order_status' => OrderStatus::Cancelled->value, 'penalty_free' => $penaltyFree],
                ipAddress: $ipAddress,
            ));

            return $order;
        }, 'order.cancel');

        $recipientId = $actor->id === $updated->buyer_id ? $updated->seller_user_id : $updated->buyer_id;
        $targetPath = $recipientId === $updated->buyer_id ? "/thuong-lai/don-hang/{$updated->id}" : "/ho-nuoi/don-hang/{$updated->id}";
        NotificationService::sendAfterCommit(
            userId: $recipientId,
            type: 'order.cancelled',
            title: 'Đơn hàng đã bị hủy',
            body: sprintf('Đơn hàng %s vừa được hủy bởi đối tác.', $updated->code),
            actionUrl: $targetPath,
            meta: ['order_id' => $updated->id, 'code' => $updated->code],
        );

        return $updated->load(self::DETAIL_RELATIONS);
    }

    private function transitionOrderStatus(
        User $actor,
        string $rawOrderId,
        OrderStatus $expectedFrom,
        OrderStatus $targetTo,
        string $eventType,
        AuditAction $auditAction,
        string $operation,
        ?string $ipAddress,
        bool $requireSettlementConfirmed = false,
    ): Order {
        $orderId = $this->parsePositiveIdOrFail($rawOrderId);
        $sellerFarmId = $this->resolveFarmerFarmIdOrFail($actor);

        /** @var Order $updated */
        $updated = $this->transactionRunner->run(function () use (
            $actor,
            $orderId,
            $sellerFarmId,
            $expectedFrom,
            $targetTo,
            $eventType,
            $auditAction,
            $ipAddress,
            $requireSettlementConfirmed,
        ): Order {
            $order = $this->lockOwnedOrderOrFail($actor, $orderId, $sellerFarmId);

            if ($order->order_status !== $expectedFrom) {
                throw new BusinessConflictException((string) __('order.invalid_transition'));
            }

            if ($requireSettlementConfirmed && $order->settlement_status !== SettlementStatus::Confirmed) {
                throw new BusinessConflictException((string) __('order.settlement_required_to_complete'));
            }

            $fromStatus = $order->order_status->value;
            $order->order_status = $targetTo;
            if ($targetTo === OrderStatus::Completed) {
                $order->completed_at = Carbon::now();
            }
            $order->row_version = $order->row_version + 1;
            $order->save();

            $this->recordOrderEvent(
                order: $order,
                dimension: OrderEventDimension::Order,
                eventType: $eventType,
                fromStatus: $fromStatus,
                toStatus: $targetTo->value,
                actorUserId: $actor->id,
                payload: ['row_version' => $order->row_version],
                note: null,
            );

            $this->auditLogService->record(new AuditLogEntry(
                action: $auditAction,
                entityType: AuditEntityType::Order,
                entityId: $order->id,
                actorUserId: $actor->id,
                oldValues: ['order_status' => $fromStatus],
                newValues: ['order_status' => $targetTo->value],
                ipAddress: $ipAddress,
            ));

            return $order;
        }, $operation);

        $recipientId = $actor->id === $updated->buyer_id ? $updated->seller_user_id : $updated->buyer_id;
        $targetPath = $recipientId === $updated->buyer_id ? "/thuong-lai/don-hang/{$updated->id}" : "/ho-nuoi/don-hang/{$updated->id}";
        NotificationService::sendAfterCommit(
            userId: $recipientId,
            type: $eventType,
            title: 'Cập nhật trạng thái đơn hàng',
            body: sprintf('Đơn hàng %s đã chuyển sang trạng thái %s.', $updated->code, $targetTo->value),
            actionUrl: $targetPath,
            meta: ['order_id' => $updated->id, 'code' => $updated->code, 'order_status' => $targetTo->value],
        );

        return $updated->load(self::DETAIL_RELATIONS);
    }

    public function parsePositiveIdOrFail(string $rawId): int
    {
        if (preg_match('/^[1-9]\d*$/', $rawId) !== 1) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $validated = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($validated === false) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return (int) $validated;
    }

    public function resolveFarmerFarmIdOrFail(User $actor): ?int
    {
        if (! $actor->hasRole(RoleCode::Farmer)) {
            return null;
        }

        $farmId = Farm::withTrashed()
            ->where('owner_user_id', $actor->id)
            ->value('id');

        if ($farmId === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return (int) $farmId;
    }

    public function lockOwnedOrderOrFail(User $actor, int $orderId, ?int $sellerFarmId): Order
    {
        $order = Order::query()
            ->whereKey($orderId)
            ->lockForUpdate()
            ->first();

        if (! $order instanceof Order) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        if ($actor->hasRole(RoleCode::Trader) && $order->buyer_id === $actor->id) {
            return $order;
        }

        if ($actor->hasRole(RoleCode::Farmer) && $sellerFarmId !== null && $order->seller_farm_id === $sellerFarmId) {
            return $order;
        }

        throw new ResourceNotFoundException((string) __('validation.not_found'));
    }

    /**
     * @return Builder<Order>|null
     */
    private function scopedReadQueryForUser(User $user): ?Builder
    {
        if ($user->hasRole(RoleCode::Trader)) {
            return Order::query()->where('buyer_id', $user->id);
        }

        if ($user->hasRole(RoleCode::Farmer)) {
            $farmId = Farm::withTrashed()
                ->where('owner_user_id', $user->id)
                ->value('id');

            if ($farmId === null) {
                return null;
            }

            return Order::query()->where('seller_farm_id', (int) $farmId);
        }

        return null;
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
