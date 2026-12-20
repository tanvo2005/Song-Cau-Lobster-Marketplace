<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderPayment;
use App\Models\SettlementConfirmation;
use App\Support\DecimalQuantity;
use App\Support\VndMoney;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource chi tiết đơn hàng chỉ đọc cho Admin (S6-03, không SĐT/email/địa chỉ/tọa độ/user_id nội bộ).
 *
 * @mixin Order
 */
final class AdminOrderDetailResource extends JsonResource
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

        $settlementData = null;
        if ($order->relationLoaded('settlement') && $order->settlement !== null) {
            $s = $order->settlement;
            $confs = ['buyer' => null, 'seller' => null];
            if ($s->relationLoaded('confirmations')) {
                /** @var SettlementConfirmation $conf */
                foreach ($s->confirmations as $conf) {
                    if ($conf->revision_no === $s->revision_no && array_key_exists($conf->party, $confs)) {
                        $confs[$conf->party] = [
                            'decision' => $conf->decision,
                            'note' => $conf->note,
                            'created_at' => $conf->created_at?->toISOString(),
                        ];
                    }
                }
            }
            $settlementData = [
                'actual_weight_kg' => $s->actual_weight_kg !== null ? DecimalQuantity::normalize($s->actual_weight_kg) : null,
                'final_unit_price' => $s->final_unit_price,
                'adjustment_amount' => $s->adjustment_amount,
                'adjustment_note' => $s->adjustment_note,
                'final_amount' => $s->final_amount,
                'weighed_at' => $s->weighed_at?->toISOString(),
                'revision_no' => $s->revision_no,
                'confirmations' => $confs,
            ];
        }

        $paymentsData = [];
        if ($order->relationLoaded('payments')) {
            /** @var OrderPayment $pay */
            foreach ($order->payments as $pay) {
                $paymentsData[] = [
                    'id' => $pay->id,
                    'method' => $pay->method->value,
                    'amount' => $pay->amount,
                    'paid_at' => $pay->paid_at?->toISOString(),
                    'note' => $pay->note,
                    'status' => $pay->status->value,
                    'confirmed_at' => $pay->confirmed_at?->toISOString(),
                    'created_at' => $pay->created_at?->toISOString(),
                ];
            }
        }

        $eventsData = [];
        if ($order->relationLoaded('events')) {
            /** @var OrderEvent $ev */
            foreach ($order->events as $ev) {
                $eventsData[] = [
                    'id' => $ev->id,
                    'dimension' => $ev->dimension->value,
                    'event_type' => $ev->event_type,
                    'from_status' => $ev->from_status,
                    'to_status' => $ev->to_status,
                    'note' => $ev->note,
                    'created_at' => $ev->created_at?->toISOString(),
                ];
            }
        }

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
            'delivery_terms' => $order->delivery_terms,
            'payment_terms' => $order->payment_terms,
            'expected_delivery_date' => $order->expected_delivery_date?->format('Y-m-d'),
            'cancel_reason' => $order->cancel_reason,
            'cancelled_at' => $order->cancelled_at?->toISOString(),
            'completed_at' => $order->completed_at?->toISOString(),
            'created_at' => $order->created_at?->toISOString(),
            'updated_at' => $order->updated_at?->toISOString(),
            'buyer_display_name' => $buyerDisplay,
            'seller_farm_name' => $order->sellerFarm->name ?? 'Hộ nuôi',
            'listing' => $order->listing === null ? null : [
                'id' => $order->listing->id,
                'title' => $order->listing->title,
                'area' => $order->listing->area === null ? null : [
                    'id' => $order->listing->area->id,
                    'name' => $order->listing->area->name,
                ],
            ],
            'species' => $order->species === null ? null : [
                'id' => $order->species->id,
                'name' => $order->species->name,
            ],
            'size_grade' => $order->sizeGrade === null ? null : [
                'id' => $order->sizeGrade->id,
                'name' => $order->sizeGrade->name,
            ],
            'settlement' => $settlementData,
            'payments' => $paymentsData,
            'events' => $eventsData,
        ];
    }
}
