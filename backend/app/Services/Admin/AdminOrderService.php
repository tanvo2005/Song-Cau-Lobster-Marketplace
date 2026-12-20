<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Data\Audit\AuditLogEntry;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Order;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

final class AdminOrderService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array{
     *     order_status: ?string,
     *     payment_status: ?string,
     *     settlement_status: ?string,
     *     code: ?string,
     *     date_from: ?string,
     *     date_to: ?string,
     *     per_page: int
     * }  $filters
     * @return LengthAwarePaginator<int, Order>
     */
    public function listForAdmin(array $filters): LengthAwarePaginator
    {
        $query = Order::query()->with([
            'rfq:id,code',
            'species:id,name',
            'sizeGrade:id,name',
            'sellerFarm' => static function (BelongsTo $relation): void {
                $relation->withTrashed()->select(['id', 'name']);
            },
            'buyer' => static function (BelongsTo $relation): void {
                $relation->withTrashed()->select(['id', 'full_name'])->with('traderProfile:user_id,business_name');
            },
            'settlement:id,order_id,final_amount',
        ]);

        if ($filters['order_status'] !== null) {
            $query->where('order_status', $filters['order_status']);
        }
        if ($filters['payment_status'] !== null) {
            $query->where('payment_status', $filters['payment_status']);
        }
        if ($filters['settlement_status'] !== null) {
            $query->where('settlement_status', $filters['settlement_status']);
        }
        if ($filters['code'] !== null) {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['code']);
            $query->whereRaw("orders.code LIKE ? ESCAPE '!'", ['%'.$escaped.'%']);
        }
        if ($filters['date_from'] !== null) {
            $query->where('created_at', '>=', Carbon::parse($filters['date_from'])->startOfDay());
        }
        if ($filters['date_to'] !== null) {
            $query->where('created_at', '<=', Carbon::parse($filters['date_to'])->endOfDay());
        }

        return $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page']);
    }

    public function getDetailForAdmin(User $admin, string $rawOrderId, ?string $ip = null): Order
    {
        $orderId = $this->parsePositiveIdOrFail($rawOrderId);

        $order = Order::query()
            ->whereKey($orderId)
            ->with([
                'rfq:id,code',
                'listing' => static function (BelongsTo $relation): void {
                    $relation->withTrashed()->select(['id', 'title', 'area_id'])->with('area:id,name');
                },
                'species:id,name',
                'sizeGrade:id,name',
                'sellerFarm' => static function (BelongsTo $relation): void {
                    $relation->withTrashed()->select(['id', 'name']);
                },
                'buyer' => static function (BelongsTo $relation): void {
                    $relation->withTrashed()->select(['id', 'full_name'])->with('traderProfile:user_id,business_name');
                },
                'settlement.confirmations',
                'payments',
                'events',
            ])
            ->first();

        if (! $order instanceof Order) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $this->auditLogService->record(new AuditLogEntry(
            action: AuditAction::OrderAdminView,
            entityType: AuditEntityType::Order,
            entityId: $order->id,
            actorUserId: $admin->id,
            newValues: [
                'order_id' => $order->id,
                'admin_id' => $admin->id,
            ],
            ipAddress: $ip,
        ));

        return $order;
    }

    private function parsePositiveIdOrFail(string $raw): int
    {
        if (preg_match('/^[1-9]\d*$/', $raw) !== 1) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }
        $val = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($val === false) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return (int) $val;
    }
}
