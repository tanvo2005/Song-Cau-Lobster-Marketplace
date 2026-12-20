<?php

declare(strict_types=1);

namespace App\Http\Requests\Order;

use App\Enums\OfflinePaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreOrderPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('note'))) {
            $trimmed = trim($this->input('note'));
            $this->merge(['note' => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', 'string', Rule::in(OfflinePaymentMethod::values())],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'paid_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array{method: OfflinePaymentMethod, amount: int, paid_at: ?string, note: ?string}
     */
    public function payload(): array
    {
        $validated = $this->validated();

        return [
            'method' => OfflinePaymentMethod::from((string) $validated['method']),
            'amount' => (int) $validated['amount'],
            'paid_at' => isset($validated['paid_at']) ? (string) $validated['paid_at'] : null,
            'note' => isset($validated['note']) ? (string) $validated['note'] : null,
        ];
    }
}
