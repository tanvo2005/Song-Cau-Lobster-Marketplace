<?php

declare(strict_types=1);

namespace App\Http\Resources\Rfq;

use App\Enums\RoleCode;
use App\Models\Rfq;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource JSON thông tin liên hệ đối tác sau khi thỏa thuận được xác nhận (S4-06b, BR23, Q-S4-7).
 * Chỉ trả họ tên và SĐT của đối tác; tuyệt đối không trả email, địa chỉ hay tọa độ bè.
 *
 * @mixin Rfq
 */
final class RfqPartnerContactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Rfq $rfq */
        $rfq = $this->resource;
        $user = $request->user();
        $isBuyer = $user instanceof User && $user->hasRole(RoleCode::Trader);

        if ($isBuyer) {
            $farm = $rfq->sellerFarm;
            $owner = $farm?->owner;
            $fullName = ($farm !== null && trim((string) $farm->representative_name) !== '')
                ? $farm->representative_name
                : $owner?->full_name;
            $phone = ($farm !== null && trim((string) $farm->phone) !== '')
                ? $farm->phone
                : $owner?->phone;

            return [
                'rfq_id' => $rfq->id,
                'rfq_code' => $rfq->code,
                'viewer_side' => 'buyer',
                'partner_side' => 'seller',
                'full_name' => $fullName,
                'farm_name' => $farm?->name,
                'phone' => $phone,
            ];
        }

        $buyer = $rfq->buyer;

        return [
            'rfq_id' => $rfq->id,
            'rfq_code' => $rfq->code,
            'viewer_side' => 'seller',
            'partner_side' => 'buyer',
            'full_name' => $buyer?->full_name,
            'business_name' => $buyer?->traderProfile?->business_name,
            'phone' => $buyer?->phone,
        ];
    }
}
