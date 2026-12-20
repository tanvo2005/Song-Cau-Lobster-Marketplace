<?php

declare(strict_types=1);

namespace App\Services\Rfq;

use App\Data\Audit\AuditLogEntry;
use App\Data\Rfq\ExpireStaleRfqsResult;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Services\Audit\AuditLogService;
use App\Support\TransactionRunner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Quét và hết hạn tự động RFQ & báo giá quá hạn theo từng RFQ riêng lẻ (S4-05b).
 *
 * Tuân thủ tuyệt đối:
 *  - Q-S4-11: rfqs.expires_at chỉ chi phối RFQ ở trạng thái sent; khi đã quoted/responding
 *    chỉ kiểm tra quotations.valid_until (không xét rfqs.expires_at).
 *  - ADR-0006 §15: khóa dòng rfqs theo PK trước tiên; khóa quotations theo PK; cấm ORDER BY ... FOR UPDATE;
 *    cấm UPDATE hàng loạt; không khóa supply_listings (Q-S4-5(c)).
 */
final class RfqExpirationService
{
    private const CHUNK_SIZE = 100;

    public const TRIGGER_COMMAND = 'command';

    public const TRIGGER_SCHEDULE = 'schedule';

    public const CONSECUTIVE_FAILURES_CACHE_KEY = 'rfq:expire-stale:consecutive_failures';

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    public function expireStale(string $trigger = self::TRIGGER_COMMAND): ExpireStaleRfqsResult
    {
        $normalizedTrigger = $this->normalizeTrigger($trigger);
        $cutoff = now();

        $expiredRfqs = 0;
        $expiredQuotations = 0;
        $skipped = 0;
        $failed = 0;

        // Nhóm 1: RFQ ở trạng thái sent và expires_at <= cutoff (đọc thường theo lô chunkById)
        Rfq::query()
            ->select('id')
            ->where('status', RfqStatus::Sent->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $cutoff)
            ->chunkById(self::CHUNK_SIZE, function (Collection $candidates) use (
                $normalizedTrigger,
                &$expiredRfqs,
                &$skipped,
                &$failed,
            ): void {
                foreach ($candidates as $candidate) {
                    try {
                        if ($this->expireSentRfq((int) $candidate->id, $normalizedTrigger)) {
                            $expiredRfqs++;
                        } else {
                            $skipped++;
                        }
                    } catch (Throwable $exception) {
                        $failed++;
                        Log::error('Failed to expire stale sent RFQ.', [
                            'rfq_id' => (int) $candidate->id,
                            'trigger' => $normalizedTrigger,
                            'exception_class' => $exception::class,
                        ]);
                    }
                }
            }, 'id');

        // Nhóm 2: Báo giá ở trạng thái sent và valid_until <= cutoff (Q-S4-11: chỉ xét valid_until)
        Quotation::query()
            ->select(['id', 'rfq_id'])
            ->where('status', QuotationStatus::Sent->value)
            ->whereNotNull('valid_until')
            ->where('valid_until', '<=', $cutoff)
            ->chunkById(self::CHUNK_SIZE, function (Collection $candidates) use (
                $normalizedTrigger,
                &$expiredRfqs,
                &$expiredQuotations,
                &$skipped,
                &$failed,
            ): void {
                foreach ($candidates as $candidate) {
                    try {
                        if ($this->expireNegotiatingRfq((int) $candidate->rfq_id, (int) $candidate->id, $normalizedTrigger)) {
                            $expiredRfqs++;
                            $expiredQuotations++;
                        } else {
                            $skipped++;
                        }
                    } catch (Throwable $exception) {
                        $failed++;
                        Log::error('Failed to expire stale negotiating RFQ quotation.', [
                            'rfq_id' => (int) $candidate->rfq_id,
                            'quotation_id' => (int) $candidate->id,
                            'trigger' => $normalizedTrigger,
                            'exception_class' => $exception::class,
                        ]);
                    }
                }
            }, 'id');

        $result = new ExpireStaleRfqsResult(
            expiredRfqs: $expiredRfqs,
            expiredQuotations: $expiredQuotations,
            skipped: $skipped,
            failed: $failed,
        );

        $this->recordCronHealth($result, $normalizedTrigger);

        return $result;
    }

    /**
     * Giám sát cron lỗi lặp lại (S4-H): đếm số lượt lỗi liên tiếp trong Cache, cảnh báo critical khi vượt ngưỡng,
     * và reset về 0 khi có lượt chạy sạch.
     */
    private function recordCronHealth(ExpireStaleRfqsResult $result, string $trigger): void
    {
        $threshold = max(1, (int) config('rfq.expire_failure_alert_threshold', 3));

        if ($result->failed === 0) {
            Cache::put(self::CONSECUTIVE_FAILURES_CACHE_KEY, 0, now()->addDay());

            return;
        }

        $previous = (int) Cache::get(self::CONSECUTIVE_FAILURES_CACHE_KEY, 0);
        $consecutive = $previous + 1;
        Cache::put(self::CONSECUTIVE_FAILURES_CACHE_KEY, $consecutive, now()->addDay());

        if ($consecutive >= $threshold) {
            Log::critical('rfq:expire-stale failed consecutively and reached alert threshold.', [
                'trigger' => $trigger,
                'failed' => $result->failed,
                'consecutive_failures' => $consecutive,
                'threshold' => $threshold,
            ]);
        }
    }

    /**
     * Hết hạn 1 RFQ ở trạng thái sent trong giao dịch riêng (khóa rfqs theo PK trước tiên).
     * Trả true nếu đã chuyển sang expired, false nếu bỏ qua (idempotent / trạng thái đã đổi).
     */
    public function expireSentRfq(int $rfqId, string $trigger = self::TRIGGER_COMMAND): bool
    {
        $normalizedTrigger = $this->normalizeTrigger($trigger);

        /** @var bool $expired */
        $expired = $this->transactionRunner->run(function () use ($rfqId, $normalizedTrigger): bool {
            $rfq = Rfq::query()
                ->whereKey($rfqId)
                ->lockForUpdate()
                ->first();

            $now = now();

            if (
                $rfq === null
                || $rfq->status !== RfqStatus::Sent
                || $rfq->expires_at === null
                || $rfq->expires_at->gt($now)
            ) {
                return false;
            }

            $rfq->status = RfqStatus::Expired;
            $rfq->closed_by = null;
            $rfq->close_reason = null;
            $rfq->closed_at = $now;
            $rfq->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::RfqExpire,
                entityType: AuditEntityType::Rfq,
                entityId: $rfq->id,
                actorUserId: null,
                oldValues: [
                    'status' => RfqStatus::Sent->value,
                ],
                newValues: [
                    'status' => RfqStatus::Expired->value,
                    'trigger' => $normalizedTrigger,
                ],
                ipAddress: null,
            ));

            return true;
        }, 'rfq.expire_sent');

        return $expired;
    }

    /**
     * Hết hạn 1 RFQ đang thương lượng (quoted/responding) cùng báo giá sent quá hạn trong giao dịch riêng.
     * Luật khóa ADR-0006 §15: khóa rfqs PK trước -> khóa quotations PK; không khóa supply_listings.
     * Ghi cả quotation.expire và rfq.expire (actor_user_id = NULL) trong cùng transaction.
     */
    public function expireNegotiatingRfq(int $rfqId, int $quotationId, string $trigger = self::TRIGGER_COMMAND): bool
    {
        $normalizedTrigger = $this->normalizeTrigger($trigger);

        /** @var bool $expired */
        $expired = $this->transactionRunner->run(function () use ($rfqId, $quotationId, $normalizedTrigger): bool {
            $rfq = Rfq::query()
                ->whereKey($rfqId)
                ->lockForUpdate()
                ->first();

            $now = now();

            if (
                $rfq === null
                || ($rfq->status !== RfqStatus::Quoted && $rfq->status !== RfqStatus::Responding)
            ) {
                return false;
            }

            $quotation = Quotation::query()
                ->whereKey($quotationId)
                ->where('rfq_id', $rfq->id)
                ->lockForUpdate()
                ->first();

            if (
                $quotation === null
                || $quotation->status !== QuotationStatus::Sent
                || $quotation->valid_until === null
                || $quotation->valid_until->gt($now)
            ) {
                return false;
            }

            $previousRfqStatus = $rfq->status->value;

            $quotation->status = QuotationStatus::Expired;
            $quotation->responded_by = null;
            $quotation->responded_at = $now;
            $quotation->reject_reason = null;
            $quotation->save();

            $rfq->status = RfqStatus::Expired;
            $rfq->closed_by = null;
            $rfq->close_reason = null;
            $rfq->closed_at = $now;
            $rfq->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::QuotationExpire,
                entityType: AuditEntityType::Quotation,
                entityId: $quotation->id,
                actorUserId: null,
                oldValues: [
                    'status' => QuotationStatus::Sent->value,
                ],
                newValues: [
                    'rfq_id' => $rfq->id,
                    'version_no' => $quotation->version_no,
                    'status' => QuotationStatus::Expired->value,
                    'trigger' => $normalizedTrigger,
                ],
                ipAddress: null,
            ));

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::RfqExpire,
                entityType: AuditEntityType::Rfq,
                entityId: $rfq->id,
                actorUserId: null,
                oldValues: [
                    'status' => $previousRfqStatus,
                ],
                newValues: [
                    'status' => RfqStatus::Expired->value,
                    'expired_quotation_id' => $quotation->id,
                    'trigger' => $normalizedTrigger,
                ],
                ipAddress: null,
            ));

            return true;
        }, 'rfq.expire_negotiating');

        return $expired;
    }

    private function normalizeTrigger(string $trigger): string
    {
        return $trigger === self::TRIGGER_SCHEDULE
            ? self::TRIGGER_SCHEDULE
            : self::TRIGGER_COMMAND;
    }
}
