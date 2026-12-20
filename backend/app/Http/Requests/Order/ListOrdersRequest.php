<?php

declare(strict_types=1);

namespace App\Http\Requests\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SettlementStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListOrdersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'order_status' => ['nullable', 'string', Rule::in(OrderStatus::values())],
            'payment_status' => ['nullable', 'string', Rule::in(PaymentStatus::values())],
            'settlement_status' => ['nullable', 'string', Rule::in(SettlementStatus::values())],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{order_status: ?string, payment_status: ?string, settlement_status: ?string, per_page: int}
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'order_status' => isset($validated['order_status']) ? (string) $validated['order_status'] : null,
            'payment_status' => isset($validated['payment_status']) ? (string) $validated['payment_status'] : null,
            'settlement_status' => isset($validated['settlement_status']) ? (string) $validated['settlement_status'] : null,
            'per_page' => isset($validated['per_page']) ? (int) $validated['per_page'] : 20,
        ];
    }
}
