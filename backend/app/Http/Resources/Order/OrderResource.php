<?php

declare(strict_types=1);

namespace App\Http\Resources\Order;

use App\Enums\RoleCode;
use App\Models\Order;
use App\Models\User;
use App\Support\DecimalQuantity;
use App\Support\VndMoney;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource JSON đơn hàng cho 2 bên (TRADER / FARMER).
 * Luôn tách biệt 3 trục trạng thái (order_status, payment_status, settlement_status) theo BR20.
 *
 * @mixin Order
 */
final class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;
        $user = $request->user();
        $viewerSide = ($user instanceof User && $user->hasRole(RoleCode::Trader)) ? 'buyer' : 'seller';

        $agreedQty = DecimalQuantity::normalize($order->agreed_quantity_kg);
        $estimatedTotal = VndMoney::calculateRoundedTotal($agreedQty, $order->agreed_unit_price);

        $listing = $order->listing;
        $listingArea = $listing?->area;
        $species = $order->species;
        $sizeGrade = $order->sizeGrade;

        $counterparty = null;
        if ($viewerSide === 'buyer') {
            $farm = $order->sellerFarm;
            if ($farm !== null) {
                $counterparty = [
                    'type' => 'seller_farm',
                    'id' => $farm->id,
                    'name' => $farm->name,
                    'representative_name' => $farm->representative_name,
                    'verification_status' => $farm->verification_status->value,
                ];
            }
        } else {
            $buyer = $order->buyer;
            if ($buyer !== null) {
                $counterparty = [
                    'type' => 'buyer',
                    'id' => $buyer->id,
                    'full_name' => $buyer->full_name,
                    'business_name' => $buyer->traderProfile?->business_name,
                ];
            }
        }

        return [
            'id' => $order->id,
            'code' => $order->code,
            'rfq_id' => $order->rfq_id,
            'rfq_code' => $order->rfq?->code,
            'quotation_id' => $order->quotation_id,
            'listing_id' => $order->listing_id,
            'viewer_side' => $viewerSide,
            'agreed_quantity_kg' => $agreedQty,
            'agreed_unit_price' => $order->agreed_unit_price,
            'estimated_total_vnd' => $estimatedTotal,
            'delivery_terms' => $order->delivery_terms,
            'payment_terms' => $order->payment_terms,
            'expected_delivery_date' => $order->expected_delivery_date?->format('Y-m-d'),
            'order_status' => $order->order_status->value,
            'payment_status' => $order->payment_status->value,
            'settlement_status' => $order->settlement_status->value,
            'cancel_reason' => $order->cancel_reason,
            'cancelled_at' => $order->cancelled_at?->toISOString(),
            'completed_at' => $order->completed_at?->toISOString(),
            'row_version' => $order->row_version,
            'created_at' => $order->created_at?->toISOString(),
            'updated_at' => $order->updated_at?->toISOString(),
            'listing' => $listing === null ? null : [
                'id' => $listing->id,
                'title' => $listing->title,
                'status' => $listing->status->value,
                'area' => $listingArea === null ? null : [
                    'id' => $listingArea->id,
                    'code' => $listingArea->code,
                    'name' => $listingArea->name,
                ],
            ],
            'species' => $species === null ? null : [
                'id' => $species->id,
                'code' => $species->code,
                'name' => $species->name,
            ],
            'size_grade' => $sizeGrade === null ? null : [
                'id' => $sizeGrade->id,
                'code' => $sizeGrade->code,
                'name' => $sizeGrade->name,
                'min_weight_g' => $sizeGrade->min_weight_g,
                'max_weight_g' => $sizeGrade->max_weight_g,
            ],
            'counterparty' => $counterparty,
            'settlement' => $order->relationLoaded('settlement') && $order->settlement !== null
                ? (new OrderSettlementResource($order->settlement))->resolve($request)
                : null,
        ];
    }
}
