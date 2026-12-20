<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Data\Audit\AuditLogEntry;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\OrderEventDimension;
use App\Enums\SettlementStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Models\OrderSettlement;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\DecimalQuantity;
use App\Support\TransactionRunner;
use App\Support\VndMoney;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class OrderSettlementService
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    public function getSettlement(User $actor, string $rawOrderId): ?OrderSettlement
    {
        $order = $this->orderService->findForUserOrFail($actor, $rawOrderId);
        $settlement = $order->settlement()->with('recorder:id,full_name')->first();

        return $settlement instanceof OrderSettlement ? $settlement : null;
    }

    /**
     * Ghi nhận hoặc cập nhật số liệu cân thực tế & đơn giá cuối (S5-03, BR16, BR17, BR26).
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

            // Đọc thường ID settlement dưới mutex orders PK, sau đó khóa theo PK nếu đã tồn tại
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

                $requiresRevisionNote = in_array(
                    $order->settlement_status,
                    [SettlementStatus::Confirmed, SettlementStatus::Disputed],
                    true,
                );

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

        return $saved->load('recorder:id,full_name');
    }
}
