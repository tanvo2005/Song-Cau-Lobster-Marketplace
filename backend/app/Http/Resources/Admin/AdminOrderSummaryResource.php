<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Order;
use App\Support\DecimalQuantity;
use App\Support\VndMoney;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource danh sách đơn hàng chỉ đọc cho Admin (S6-03, không PII).
 *
 * @mixin Order
 */
final class AdminOrderSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;
        $agreedQty = DecimalQuantity::normalize($order->agreed_quantity_kg);

        $buyerDisplay = $order->buyer?->traderProfile->business_name
            ?? $order->buyer->full_name
            ?? 'Thương lái';

        return [
            'id' => $order->id,
            'code' => $order->code,
            'rfq_code' => $order->rfq?->code,
            'order_status' => $order->order_status->value,
            'payment_status' => $order->payment_status->value,
            'settlement_status' => $order->settlement_status->value,
            'agreed_quantity_kg' => $agreedQty,
            'agreed_unit_price' => $order->agreed_unit_price,
            'estimated_total_vnd' => VndMoney::calculateRoundedTotal($agreedQty, $order->agreed_unit_price),
            'final_amount_vnd' => $order->relationLoaded('settlement') ? $order->settlement?->final_amount : null,
            'buyer_display_name' => $buyerDisplay,
            'seller_farm_name' => $order->sellerFarm->name ?? 'Hộ nuôi',
            'species' => $order->species === null ? null : [
                'id' => $order->species->id,
                'name' => $order->species->name,
            ],
            'size_grade' => $order->sizeGrade === null ? null : [
                'id' => $order->sizeGrade->id,
                'name' => $order->sizeGrade->name,
            ],
            'created_at' => $order->created_at?->toISOString(),
            'updated_at' => $order->updated_at?->toISOString(),
        ];
    }
}
