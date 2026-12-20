<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Data\Audit\AuditLogEntry;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\OrderEventDimension;
use App\Enums\OrderStatus;
use App\Enums\RoleCode;
use App\Enums\SettlementStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Models\OrderEvent;
use App\Models\OrderSettlement;
use App\Models\SettlementConfirmation;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\DecimalQuantity;
use App\Support\TransactionRunner;
use App\Support\VndMoney;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class OrderSettlementService
{
    private const MYSQL_DUPLICATE_KEY_CODE = 1062;

    public function __construct(
        private readonly OrderService $orderService,
        private readonly OrderPaymentService $orderPaymentService,
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    public function getSettlement(User $actor, string $rawOrderId): ?OrderSettlement
    {
        $order = $this->orderService->findForUserOrFail($actor, $rawOrderId);
        $settlement = $order->settlement()
            ->with(['recorder:id,full_name', 'confirmations.user:id,full_name'])
            ->first();

        return $settlement instanceof OrderSettlement ? $settlement : null;
    }

    /**
     * Ghi nhận hoặc cập nhật số liệu cân thực tế & đơn giá cuối (S5-03/S5-04, BR16, BR17, BR26).
     * Khóa PK-only: orders PK -> order_settlements PK (nếu đã tồn tại).
     *
     * @param  array{actual_weight_kg: string, final_unit_price: int, adjustment_amount: int, adjustment_note: ?string, weighed_at: ?string}  $data
     */
    public function recordSettlement(User $actor, string $rawOrderId, array $data, ?string $ipAddress = null): OrderSettlement
    {
        $orderId = $this->orderService->parsePositiveIdOrFail($rawOrderId);
        $sellerFarmId = $this->orderService->resolveFarmerFarmIdOrFail($actor);

        $baseTotal = VndMoney::calculateRoundedTotal($data['actual_weight_kg'], $data['final_unit_price']);
        $expectedFinal = $baseTotal + $data['adjustment_amount'];
        if ($expectedFinal < 0) {
            throw ValidationException::withMessages([
                'adjustment_amount' => [(string) __('order.settlement_negative_total')],
            ]);
        }

        /** @var OrderSettlement $saved */
        $saved = $this->transactionRunner->run(function () use ($actor, $orderId, $sellerFarmId, $data, $ipAddress): OrderSettlement {
            // 1. Khóa orders PK
            $order = $this->orderService->lockOwnedOrderOrFail($actor, $orderId, $sellerFarmId);

            if (! $order->order_status->allowsSettlementEdit()) {
                throw new BusinessConflictException((string) __('order.settlement_not_allowed'));
            }

            $existingId = OrderSettlement::query()
                ->where('order_id', $order->id)
                ->value('id');

            $settlement = $existingId !== null
                ? OrderSettlement::query()->whereKey((int) $existingId)->lockForUpdate()->first()
                : null;

            $oldSnapshot = null;
            $fromSettlementStatus = $order->settlement_status->value;
            $isRevisionBump = false;

            if ($settlement instanceof OrderSettlement) {
                $oldSnapshot = [
                    'revision_no' => $settlement->revision_no,
                    'actual_weight_kg' => $settlement->actual_weight_kg !== null
                        ? DecimalQuantity::normalize($settlement->actual_weight_kg)
                        : null,
                    'final_unit_price' => $settlement->final_unit_price,
                    'adjustment_amount' => $settlement->adjustment_amount,
                    'adjustment_note' => $settlement->adjustment_note,
                    'final_amount' => $settlement->final_amount,
                ];

                $hasConfirmationOnCurrentRevision = SettlementConfirmation::query()
                    ->where('settlement_id', $settlement->id)
                    ->where('revision_no', $settlement->revision_no)
                    ->exists();

                $requiresRevisionNote = $hasConfirmationOnCurrentRevision
                    || in_array($order->settlement_status, [SettlementStatus::Confirmed, SettlementStatus::Disputed], true);

                if ($requiresRevisionNote) {
                    $note = trim((string) ($data['adjustment_note'] ?? ''));
                    if (mb_strlen($note) < 5) {
                        throw ValidationException::withMessages([
                            'adjustment_note' => [(string) __('order.settlement_note_required')],
                        ]);
                    }
                    $settlement->revision_no = $settlement->revision_no + 1;
                    $isRevisionBump = true;
                }
            } else {
                $settlement = new OrderSettlement;
                $settlement->order_id = $order->id;
                $settlement->revision_no = 1;
            }

            $settlement->actual_weight_kg = $data['actual_weight_kg'];
            $settlement->final_unit_price = $data['final_unit_price'];
            $settlement->adjustment_amount = $data['adjustment_amount'];
            $settlement->adjustment_note = $data['adjustment_note'];
            $settlement->weighed_at = $data['weighed_at'] !== null
                ? Carbon::parse($data['weighed_at'])
                : Carbon::now();
            $settlement->recorded_by = $actor->id;
            $settlement->save();

            // Đọc lại từ CSDL để lấy chính xác cột sinh STORED GENERATED final_amount (BR17)
            $settlement->refresh();

            $order->settlement_status = SettlementStatus::PendingConfirmation;
            $order->row_version = $order->row_version + 1;
            $order->save();

            if ($settlement->final_amount !== null) {
                $this->orderPaymentService->recalculateOrderPaymentStatus($order, $settlement->final_amount);
            }

            $newSnapshot = [
                'revision_no' => $settlement->revision_no,
                'actual_weight_kg' => DecimalQuantity::normalize((string) $settlement->actual_weight_kg),
                'final_unit_price' => $settlement->final_unit_price,
                'adjustment_amount' => $settlement->adjustment_amount,
                'adjustment_note' => $settlement->adjustment_note,
                'final_amount' => $settlement->final_amount,
            ];

            $this->orderService->recordOrderEvent(
                order: $order,
                dimension: OrderEventDimension::Settlement,
                eventType: $isRevisionBump ? 'settlement.revised' : 'settlement.recorded',
                fromStatus: $fromSettlementStatus,
                toStatus: SettlementStatus::PendingConfirmation->value,
                actorUserId: $actor->id,
                payload: [
                    'old' => $oldSnapshot,
                    'new' => $newSnapshot,
                ],
                note: $settlement->adjustment_note,
            );

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::OrderSettlementRecord,
                entityType: AuditEntityType::OrderSettlement,
                entityId: $settlement->id,
                actorUserId: $actor->id,
                oldValues: $oldSnapshot !== null ? ['revision_no' => $oldSnapshot['revision_no'], 'final_amount' => $oldSnapshot['final_amount']] : null,
                newValues: ['order_id' => $order->id, 'revision_no' => $settlement->revision_no, 'final_amount' => $settlement->final_amount],
                ipAddress: $ipAddress,
            ));

            return $settlement;
        }, 'order.settlement.record');

        return $saved->load(['recorder:id,full_name', 'confirmations.user:id,full_name']);
    }

    public function confirmSettlement(User $actor, string $rawOrderId, ?string $note = null, ?string $ipAddress = null): OrderSettlement
    {
        return $this->respondToSettlement(
            actor: $actor,
            rawOrderId: $rawOrderId,
            decision: 'confirmed',
            note: $note,
            ipAddress: $ipAddress,
        );
    }

    public function disputeSettlement(User $actor, string $rawOrderId, string $note, ?string $ipAddress = null): OrderSettlement
    {
        return $this->respondToSettlement(
            actor: $actor,
            rawOrderId: $rawOrderId,
            decision: 'disputed',
            note: $note,
            ipAddress: $ipAddress,
        );
    }

    /**
     * Dựng lịch sử các phiên bản đối soát từ order_events.payload & settlement_confirmations (Q14, BR26).
     *
     * @return list<array<string, mixed>>
     */
    public function listRevisions(User $actor, string $rawOrderId): array
    {
        $order = $this->orderService->findForUserOrFail($actor, $rawOrderId);
        $settlement = $order->settlement()->with('confirmations.user:id,full_name')->first();

        if (! $settlement instanceof OrderSettlement) {
            return [];
        }

        $events = OrderEvent::query()
            ->where('order_id', $order->id)
            ->where('dimension', OrderEventDimension::Settlement->value)
            ->whereIn('event_type', ['settlement.recorded', 'settlement.revised'])
            ->with('actor:id,full_name')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $confirmationsByRevision = [];
        /** @var SettlementConfirmation $conf */
        foreach ($settlement->confirmations as $conf) {
            $confirmationsByRevision[$conf->revision_no][$conf->party] = [
                'decision' => $conf->decision,
                'note' => $conf->note,
                'user_name' => $conf->user?->full_name,
                'created_at' => $conf->created_at?->toISOString(),
            ];
        }

        $revisionsByNo = [];
        /** @var OrderEvent $event */
        foreach ($events as $event) {
            $payload = is_array($event->payload) ? $event->payload : [];
            $newData = isset($payload['new']) && is_array($payload['new']) ? $payload['new'] : [];
            $revNo = isset($newData['revision_no']) ? (int) $newData['revision_no'] : 1;

            $revisionsByNo[$revNo] = [
                'revision_no' => $revNo,
                'event_type' => $event->event_type,
                'actual_weight_kg' => $newData['actual_weight_kg'] ?? null,
                'final_unit_price' => $newData['final_unit_price'] ?? null,
                'adjustment_amount' => $newData['adjustment_amount'] ?? 0,
                'adjustment_note' => $newData['adjustment_note'] ?? $event->note,
                'final_amount' => $newData['final_amount'] ?? null,
                'recorded_by' => $event->actor?->full_name,
                'recorded_at' => $event->created_at?->toISOString(),
                'confirmations' => [
                    'buyer' => $confirmationsByRevision[$revNo]['buyer'] ?? null,
                    'seller' => $confirmationsByRevision[$revNo]['seller'] ?? null,
                ],
            ];
        }

        ksort($revisionsByNo);

        return array_values($revisionsByNo);
    }

    private function respondToSettlement(
        User $actor,
        string $rawOrderId,
        string $decision,
        ?string $note,
        ?string $ipAddress,
    ): OrderSettlement {
        $orderId = $this->orderService->parsePositiveIdOrFail($rawOrderId);
        $sellerFarmId = $this->orderService->resolveFarmerFarmIdOrFail($actor);
        $party = $actor->hasRole(RoleCode::Trader) ? 'buyer' : 'seller';

        /** @var OrderSettlement $result */
        $result = $this->transactionRunner->run(function () use ($actor, $orderId, $sellerFarmId, $party, $decision, $note, $ipAddress): OrderSettlement {
            // 1. Khóa orders PK
            $order = $this->orderService->lockOwnedOrderOrFail($actor, $orderId, $sellerFarmId);

            if ($order->order_status === OrderStatus::Cancelled) {
                throw new BusinessConflictException((string) __('order.settlement_not_allowed'));
            }

            $settlementId = OrderSettlement::query()
                ->where('order_id', $order->id)
                ->value('id');

            if ($settlementId === null) {
                throw new BusinessConflictException((string) __('order.settlement_not_found'));
            }

            // 2. Khóa order_settlements PK
            $settlement = OrderSettlement::query()
                ->whereKey((int) $settlementId)
                ->lockForUpdate()
                ->first();

            if (! $settlement instanceof OrderSettlement) {
                throw new BusinessConflictException((string) __('order.settlement_not_found'));
            }

            $alreadyResponded = SettlementConfirmation::query()
                ->where('settlement_id', $settlement->id)
                ->where('revision_no', $settlement->revision_no)
                ->where('party', $party)
                ->exists();

            if ($alreadyResponded) {
                throw new BusinessConflictException((string) __('order.settlement_already_responded'));
            }

            $confirmation = new SettlementConfirmation;
            $confirmation->settlement_id = $settlement->id;
            $confirmation->revision_no = $settlement->revision_no;
            $confirmation->party = $party;
            $confirmation->user_id = $actor->id;
            $confirmation->decision = $decision;
            $confirmation->note = $note;

            try {
                $confirmation->save();
            } catch (QueryException $exception) {
                $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : 0;
                if ($driverCode === self::MYSQL_DUPLICATE_KEY_CODE && str_contains($exception->getMessage(), 'uq_sconf')) {
                    throw new BusinessConflictException((string) __('order.settlement_already_responded'));
                }
                throw $exception;
            }

            $fromStatus = $order->settlement_status->value;
            $toStatus = $fromStatus;

            if ($decision === 'disputed') {
                $toStatus = SettlementStatus::Disputed->value;
                $order->settlement_status = SettlementStatus::Disputed;
                $order->row_version = $order->row_version + 1;
                $order->save();
            } else {
                $confirmedPartiesCount = SettlementConfirmation::query()
                    ->where('settlement_id', $settlement->id)
                    ->where('revision_no', $settlement->revision_no)
                    ->where('decision', 'confirmed')
                    ->count();

                if ($confirmedPartiesCount >= 2) {
                    $toStatus = SettlementStatus::Confirmed->value;
                    $order->settlement_status = SettlementStatus::Confirmed;
                    $order->row_version = $order->row_version + 1;
                    $order->save();
                }
            }

            $this->orderService->recordOrderEvent(
                order: $order,
                dimension: OrderEventDimension::Settlement,
                eventType: $decision === 'confirmed' ? 'settlement.confirmed' : 'settlement.disputed',
                fromStatus: $fromStatus,
                toStatus: $toStatus,
                actorUserId: $actor->id,
                payload: [
                    'revision_no' => $settlement->revision_no,
                    'party' => $party,
                    'decision' => $decision,
                ],
                note: $note,
            );

            $this->auditLogService->record(new AuditLogEntry(
                action: $decision === 'confirmed' ? AuditAction::OrderSettlementConfirm : AuditAction::OrderSettlementDispute,
                entityType: AuditEntityType::OrderSettlement,
                entityId: $settlement->id,
                actorUserId: $actor->id,
                oldValues: ['settlement_status' => $fromStatus],
                newValues: ['settlement_status' => $toStatus, 'revision_no' => $settlement->revision_no, 'party' => $party],
                ipAddress: $ipAddress,
            ));

            return $settlement;
        }, $decision === 'confirmed' ? 'order.settlement.confirm' : 'order.settlement.dispute');

        return $result->load(['recorder:id,full_name', 'confirmations.user:id,full_name']);
    }
}
