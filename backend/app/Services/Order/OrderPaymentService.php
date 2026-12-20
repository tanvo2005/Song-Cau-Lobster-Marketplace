<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Data\Audit\AuditLogEntry;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\OfflinePaymentMethod;
use App\Enums\OrderEventDimension;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderSettlement;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\DecimalQuantity;
use App\Support\TransactionRunner;
use App\Support\VndMoney;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

final class OrderPaymentService
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    /**
     * @return array{
     *     payments: Collection<int, OrderPayment>,
     *     summary: array{target_total_vnd: int, confirmed_total_vnd: int, remaining_vnd: int, payment_status: string}
     * }
     */
    public function listPayments(User $actor, string $rawOrderId): array
    {
        $order = $this->orderService->findForUserOrFail($actor, $rawOrderId);
        $payments = $order->payments()
            ->with(['declarer:id,full_name', 'confirmer:id,full_name'])
            ->get();

        $targetTotal = $this->resolveTargetTotalVnd($order);
        $confirmedSum = 0;
        foreach ($payments as $p) {
            if ($p->status === OrderPaymentStatus::Confirmed) {
                $confirmedSum += $p->amount;
            }
        }

        return [
            'payments' => $payments,
            'summary' => [
                'target_total_vnd' => $targetTotal,
                'confirmed_total_vnd' => $confirmedSum,
                'remaining_vnd' => max(0, $targetTotal - $confirmedSum),
                'payment_status' => $order->payment_status->value,
            ],
        ];
    }

    /**
     * @param  array{method: OfflinePaymentMethod, amount: int, paid_at: ?string, note: ?string}  $data
     */
    public function declarePayment(User $actor, string $rawOrderId, array $data, ?string $ipAddress = null): OrderPayment
    {
        $orderId = $this->orderService->parsePositiveIdOrFail($rawOrderId);
        $sellerFarmId = $this->orderService->resolveFarmerFarmIdOrFail($actor);

        /** @var OrderPayment $payment */
        $payment = $this->transactionRunner->run(function () use ($actor, $orderId, $sellerFarmId, $data, $ipAddress): OrderPayment {
            // Khóa orders PK
            $order = $this->orderService->lockOwnedOrderOrFail($actor, $orderId, $sellerFarmId);

            if ($order->order_status === OrderStatus::Cancelled) {
                throw new BusinessConflictException((string) __('order.payment_not_allowed_on_cancelled'));
            }

            $p = new OrderPayment;
            $p->order_id = $order->id;
            $p->declared_by = $actor->id;
            $p->method = $data['method'];
            $p->amount = $data['amount'];
            $p->paid_at = $data['paid_at'] !== null ? Carbon::parse($data['paid_at']) : Carbon::now();
            $p->note = $data['note'];
            $p->status = OrderPaymentStatus::Declared;
            $p->save();

            $this->orderService->recordOrderEvent(
                order: $order,
                dimension: OrderEventDimension::Payment,
                eventType: 'payment.declared',
                fromStatus: $order->payment_status->value,
                toStatus: $order->payment_status->value,
                actorUserId: $actor->id,
                payload: [
                    'payment_id' => $p->id,
                    'method' => $p->method->value,
                    'amount' => $p->amount,
                ],
                note: $p->note,
            );

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::OrderPaymentDeclare,
                entityType: AuditEntityType::OrderPayment,
                entityId: $p->id,
                actorUserId: $actor->id,
                oldValues: null,
                newValues: ['order_id' => $order->id, 'method' => $p->method->value, 'amount' => $p->amount],
                ipAddress: $ipAddress,
            ));

            return $p;
        }, 'order.payment.declare');

        return $payment->load(['declarer:id,full_name', 'confirmer:id,full_name']);
    }

    public function confirmPayment(User $actor, string $rawOrderId, string $rawPaymentId, ?string $ipAddress = null): OrderPayment
    {
        return $this->respondPayment($actor, $rawOrderId, $rawPaymentId, OrderPaymentStatus::Confirmed, null, $ipAddress);
    }

    public function disputePayment(User $actor, string $rawOrderId, string $rawPaymentId, string $note, ?string $ipAddress = null): OrderPayment
    {
        return $this->respondPayment($actor, $rawOrderId, $rawPaymentId, OrderPaymentStatus::Disputed, $note, $ipAddress);
    }

    /**
     * Tính lại độc lập orders.payment_status dưới khóa orders PK đang giữ (BR20, ADR-0007 §2.4).
     */
    public function recalculateOrderPaymentStatus(Order $lockedOrder, ?int $overrideTargetTotal = null): PaymentStatus
    {
        $hasDisputed = OrderPayment::query()
            ->where('order_id', $lockedOrder->id)
            ->where('status', OrderPaymentStatus::Disputed->value)
            ->exists();

        if ($hasDisputed) {
            $newStatus = PaymentStatus::Disputed;
        } else {
            $confirmedSum = (int) OrderPayment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('status', OrderPaymentStatus::Confirmed->value)
                ->sum('amount');

            $targetTotal = $overrideTargetTotal ?? $this->resolveTargetTotalVnd($lockedOrder);

            if ($confirmedSum <= 0) {
                $newStatus = PaymentStatus::Unpaid;
            } elseif ($confirmedSum < $targetTotal) {
                $newStatus = PaymentStatus::Partial;
            } else {
                $newStatus = PaymentStatus::Paid;
            }
        }

        if ($lockedOrder->payment_status !== $newStatus) {
            $lockedOrder->payment_status = $newStatus;
            $lockedOrder->row_version = $lockedOrder->row_version + 1;
            $lockedOrder->save();
        }

        return $newStatus;
    }

    private function respondPayment(
        User $actor,
        string $rawOrderId,
        string $rawPaymentId,
        OrderPaymentStatus $targetStatus,
        ?string $note,
        ?string $ipAddress,
    ): OrderPayment {
        $orderId = $this->orderService->parsePositiveIdOrFail($rawOrderId);
        $paymentId = $this->orderService->parsePositiveIdOrFail($rawPaymentId);
        $sellerFarmId = $this->orderService->resolveFarmerFarmIdOrFail($actor);

        /** @var OrderPayment $updated */
        $updated = $this->transactionRunner->run(function () use ($actor, $orderId, $paymentId, $sellerFarmId, $targetStatus, $note, $ipAddress): OrderPayment {
            // 1. Khóa orders PK
            $order = $this->orderService->lockOwnedOrderOrFail($actor, $orderId, $sellerFarmId);

            if ($order->order_status === OrderStatus::Cancelled) {
                throw new BusinessConflictException((string) __('order.payment_not_allowed_on_cancelled'));
            }

            // 2. Khóa order_payments PK
            $payment = OrderPayment::query()
                ->whereKey($paymentId)
                ->where('order_id', $order->id)
                ->lockForUpdate()
                ->first();

            if (! $payment instanceof OrderPayment) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            if ($payment->declared_by === $actor->id) {
                throw new BusinessConflictException((string) __('order.payment_cannot_self_confirm'));
            }

            if ($payment->status !== OrderPaymentStatus::Declared) {
                throw new BusinessConflictException((string) __('order.payment_already_processed'));
            }

            $fromOrderPaymentStatus = $order->payment_status->value;
            $payment->status = $targetStatus;
            $payment->confirmed_by = $actor->id;
            $payment->confirmed_at = Carbon::now();
            if ($note !== null) {
                $payment->note = $payment->note !== null ? $payment->note.' | Phản hồi: '.$note : $note;
            }
            $payment->save();

            $newOrderPaymentStatus = $this->recalculateOrderPaymentStatus($order);

            $this->orderService->recordOrderEvent(
                order: $order,
                dimension: OrderEventDimension::Payment,
                eventType: $targetStatus === OrderPaymentStatus::Confirmed ? 'payment.confirmed' : 'payment.disputed',
                fromStatus: $fromOrderPaymentStatus,
                toStatus: $newOrderPaymentStatus->value,
                actorUserId: $actor->id,
                payload: [
                    'payment_id' => $payment->id,
                    'amount' => $payment->amount,
                    'method' => $payment->method->value,
                ],
                note: $note,
            );

            $this->auditLogService->record(new AuditLogEntry(
                action: $targetStatus === OrderPaymentStatus::Confirmed
                    ? AuditAction::OrderPaymentConfirm
                    : AuditAction::OrderPaymentDispute,
                entityType: AuditEntityType::OrderPayment,
                entityId: $payment->id,
                actorUserId: $actor->id,
                oldValues: ['status' => OrderPaymentStatus::Declared->value, 'order_payment_status' => $fromOrderPaymentStatus],
                newValues: ['status' => $targetStatus->value, 'order_payment_status' => $newOrderPaymentStatus->value],
                ipAddress: $ipAddress,
            ));

            return $payment;
        }, $targetStatus === OrderPaymentStatus::Confirmed ? 'order.payment.confirm' : 'order.payment.dispute');

        return $updated->load(['declarer:id,full_name', 'confirmer:id,full_name']);
    }

    private function resolveTargetTotalVnd(Order $order): int
    {
        $settlementFinal = OrderSettlement::query()
            ->where('order_id', $order->id)
            ->value('final_amount');

        if ($settlementFinal !== null) {
            return (int) $settlementFinal;
        }

        return VndMoney::calculateRoundedTotal(
            DecimalQuantity::normalize($order->agreed_quantity_kg),
            $order->agreed_unit_price,
        );
    }
}
