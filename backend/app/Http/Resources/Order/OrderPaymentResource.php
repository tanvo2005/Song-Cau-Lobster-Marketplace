<?php

declare(strict_types=1);

namespace App\Http\Resources\Order;

use App\Models\OrderPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderPayment
 */
final class OrderPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var OrderPayment $payment */
        $payment = $this->resource;
        $userId = $request->user()?->getAuthIdentifier();

        return [
            'id' => $payment->id,
            'order_id' => $payment->order_id,
            'method' => $payment->method->value,
            'amount' => $payment->amount,
            'paid_at' => $payment->paid_at?->toISOString(),
            'note' => $payment->note,
            'status' => $payment->status->value,
            'declared_by' => $payment->relationLoaded('declarer') && $payment->declarer !== null ? [
                'id' => $payment->declarer->id,
                'full_name' => $payment->declarer->full_name,
            ] : ['id' => $payment->declared_by, 'full_name' => null],
            'confirmed_by' => $payment->relationLoaded('confirmer') && $payment->confirmer !== null ? [
                'id' => $payment->confirmer->id,
                'full_name' => $payment->confirmer->full_name,
            ] : null,
            'confirmed_at' => $payment->confirmed_at?->toISOString(),
            'can_current_user_respond' => $payment->status->value === 'declared' && $userId !== null && (int) $userId !== $payment->declared_by,
            'created_at' => $payment->created_at?->toISOString(),
        ];
    }
}
