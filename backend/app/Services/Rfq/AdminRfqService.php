<?php

declare(strict_types=1);

namespace App\Services\Rfq;

use App\Data\Audit\AuditLogEntry;
use App\Data\Rfq\AdminRfqDetailData;
use App\Data\Rfq\ListAdminRfqsFilterData;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\RfqStatus;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\AuditLog;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\DecimalQuantity;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * Nghiệp vụ chỉ đọc phục vụ Admin giám sát RFQ và báo giá (S4-A1, FR51, ADR-0006 §19).
 */
final class AdminRfqService
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Danh sách RFQ chỉ đọc cho Admin (KHÔNG ghi audit_logs).
     *
     * @return LengthAwarePaginator<int, Rfq>
     */
    public function listForAdmin(ListAdminRfqsFilterData $filter): LengthAwarePaginator
    {
        $query = Rfq::query()->with([
            'listing' => static function (BelongsTo $relation): void {
                $relation->withTrashed();
            },
            'species',
            'sizeGrade',
            'sellerFarm' => static function (BelongsTo $relation): void {
                $relation->withTrashed()->with('area');
            },
            'buyer' => static function (BelongsTo $relation): void {
                $relation->withTrashed()->with('traderProfile');
            },
            'latestQuotation',
        ]);

        if (count($filter->statuses) === 1) {
            $query->where('status', $filter->statuses[0]->value);
        } elseif (count($filter->statuses) > 1) {
            $query->whereIn(
                'status',
                array_map(static fn (RfqStatus $status): string => $status->value, $filter->statuses),
            );
        }

        if ($filter->code !== null) {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filter->code);
            $query->whereRaw("rfqs.code LIKE ? ESCAPE '!'", ['%'.$escaped.'%']);
        }

        if ($filter->dateFrom !== null) {
            $query->where('created_at', '>=', Carbon::parse($filter->dateFrom)->startOfDay());
        }

        if ($filter->dateTo !== null) {
            $query->where('created_at', '<=', Carbon::parse($filter->dateTo)->endOfDay());
        }

        return $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($filter->perPage);
    }

    /**
     * Chi tiết một RFQ chỉ đọc cho Admin + ghi 1 bản ghi audit `rfq.admin.view` (chỉ lưu rfq_id & admin_id).
     */
    public function getDetailForAdmin(User $admin, string $rawRfqId, ?string $ipAddress = null): AdminRfqDetailData
    {
        $rfqId = $this->parsePositiveIdOrFail($rawRfqId);

        $rfq = Rfq::query()
            ->whereKey($rfqId)
            ->with([
                'listing' => static function (BelongsTo $relation): void {
                    $relation->withTrashed()->with('area');
                },
                'species',
                'sizeGrade',
                'sellerFarm' => static function (BelongsTo $relation): void {
                    $relation->withTrashed()->with('area');
                },
                'buyer' => static function (BelongsTo $relation): void {
                    $relation->withTrashed()->with('traderProfile');
                },
                'quotations.proposer' => static function (BelongsTo $relation): void {
                    $relation->withTrashed();
                },
            ])
            ->first();

        if ($rfq === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $timeline = $this->buildTimeline($rfq);

        // ADR-0006 §19.4: ghi audit chỉ lưu rfq_id và admin_id, KHÔNG lưu nội dung trao đổi
        $this->auditLogService->record(new AuditLogEntry(
            action: AuditAction::RfqAdminView,
            entityType: AuditEntityType::Rfq,
            entityId: $rfq->id,
            actorUserId: $admin->id,
            newValues: [
                'rfq_id' => $rfq->id,
                'admin_id' => $admin->id,
            ],
            ipAddress: $ipAddress,
        ));

        return new AdminRfqDetailData(
            rfq: $rfq,
            timeline: $timeline,
        );
    }

    /**
     * Dựng dòng thời gian chỉ đọc từ dữ liệu RFQ, các phiên bản báo giá và audit_logs (loại trừ rfq.admin.view).
     *
     * @return list<array{event: string, occurred_at: string|null, actor_side: string|null, summary: string}>
     */
    private function buildTimeline(Rfq $rfq): array
    {
        /** @var list<array{event: string, occurred_at: string|null, actor_side: string|null, summary: string}> $events */
        $events = [];

        $events[] = [
            'event' => 'rfq.created',
            'occurred_at' => ($rfq->sent_at ?? $rfq->created_at)?->toISOString(),
            'actor_side' => 'buyer',
            'summary' => sprintf('Thương lái gửi yêu cầu báo giá %s.', $rfq->code),
        ];

        $quotationIds = [];
        foreach ($rfq->quotations as $quotation) {
            /** @var Quotation $quotation */
            $quotationIds[] = $quotation->id;
            $sideLabel = $quotation->proposer_side->value === 'seller' ? 'Hộ nuôi' : 'Thương lái';
            $events[] = [
                'event' => $quotation->version_no === 1 ? 'quotation.create' : 'quotation.counter',
                'occurred_at' => $quotation->created_at?->toISOString(),
                'actor_side' => $quotation->proposer_side->value,
                'summary' => sprintf(
                    '%s gửi phiên bản V%d (%s VNĐ/kg · %s kg).',
                    $sideLabel,
                    $quotation->version_no,
                    number_format($quotation->unit_price, 0, ',', '.'),
                    DecimalQuantity::formatVietnamese((string) $quotation->quantity_kg),
                ),
            ];
        }

        // Bổ sung các mốc kiểm toán vòng đời từ audit_logs (loại trừ lượt xem nội bộ của Admin & xem liên hệ)
        $auditRows = AuditLog::query()
            ->where(function ($query) use ($rfq, $quotationIds): void {
                $query->where(function ($q) use ($rfq): void {
                    $q->where('entity_type', AuditEntityType::Rfq->value)
                        ->where('entity_id', $rfq->id);
                });
                if ($quotationIds !== []) {
                    $query->orWhere(function ($q) use ($quotationIds): void {
                        $q->where('entity_type', AuditEntityType::Quotation->value)
                            ->whereIn('entity_id', $quotationIds);
                    });
                }
            })
            ->whereNotIn('action', [
                AuditAction::RfqAdminView->value,
                AuditAction::RfqContactView->value,
                AuditAction::RfqCreate->value,
                AuditAction::QuotationCreate->value,
                AuditAction::QuotationCounter->value,
            ])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($auditRows as $audit) {
            $actorSide = $this->resolveAuditActorSide($rfq, $audit);
            $events[] = [
                'event' => $audit->action,
                'occurred_at' => $audit->created_at?->toISOString(),
                'actor_side' => $actorSide,
                'summary' => $this->describeAuditAction($audit->action),
            ];
        }

        usort(
            $events,
            static fn (array $a, array $b): int => strcmp((string) ($a['occurred_at'] ?? ''), (string) ($b['occurred_at'] ?? '')),
        );

        return $events;
    }

    private function resolveAuditActorSide(Rfq $rfq, AuditLog $audit): string
    {
        if ($audit->actor_user_id === null) {
            return 'system';
        }

        if ((int) $audit->actor_user_id === (int) $rfq->buyer_id) {
            return 'buyer';
        }

        return 'seller';
    }

    private function describeAuditAction(string $action): string
    {
        return match ($action) {
            AuditAction::QuotationConfirm->value => 'Hai bên chốt thỏa thuận thương lượng.',
            AuditAction::QuotationReject->value => 'Từ chối đề xuất báo giá.',
            AuditAction::RfqReject->value => 'Hộ nuôi từ chối yêu cầu báo giá.',
            AuditAction::RfqCancel->value => 'Thương lái hủy yêu cầu báo giá.',
            AuditAction::RfqExpire->value => 'Hệ thống đánh dấu yêu cầu báo giá hết hạn.',
            AuditAction::QuotationExpire->value => 'Hệ thống đánh dấu báo giá hết hạn.',
            default => $action,
        };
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
}
