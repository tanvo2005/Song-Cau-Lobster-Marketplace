<?php

declare(strict_types=1);

namespace App\Http\Resources\Order;

use App\Models\OrderEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderEvent
 */
final class OrderEventResource extends JsonResource
{
    private const LABELS = [
        'order.created' => 'Khởi tạo đơn hàng từ thỏa thuận',
        'order.confirmed' => 'Hộ nuôi xác nhận đơn hàng',
        'order.started' => 'Hộ nuôi bắt đầu thu hoạch / thực hiện đơn',
        'order.delivered' => 'Ghi nhận đã giao nhận hàng thực tế',
        'order.completed' => 'Hoàn tất đơn hàng',
        'order.cancelled' => 'Hủy đơn hàng',
        'settlement.recorded' => 'Ghi nhận số liệu cân thực tế & đối soát',
        'settlement.revised' => 'Điều chỉnh số liệu đối soát (tạo phiên bản mới)',
        'settlement.confirmed' => 'Xác nhận số liệu đối soát',
        'settlement.disputed' => 'Báo bất đồng số liệu đối soát',
        'payment.declared' => 'Khai báo thanh toán ngoại tuyến',
        'payment.confirmed' => 'Xác nhận đã nhận thanh toán ngoại tuyến',
        'payment.disputed' => 'Báo tranh chấp khoản thanh toán ngoại tuyến',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var OrderEvent $event */
        $event = $this->resource;

        return [
            'id' => $event->id,
            'order_id' => $event->order_id,
            'dimension' => $event->dimension->value,
            'event_type' => $event->event_type,
            'label' => self::LABELS[$event->event_type] ?? $event->event_type,
            'from_status' => $event->from_status,
            'to_status' => $event->to_status,
            'actor' => $event->relationLoaded('actor') && $event->actor !== null ? [
                'id' => $event->actor->id,
                'full_name' => $event->actor->full_name,
            ] : null,
            'payload' => $event->payload,
            'note' => $event->note,
            'created_at' => $event->created_at?->toISOString(),
        ];
    }
}
