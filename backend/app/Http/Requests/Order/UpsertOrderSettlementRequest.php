<?php

declare(strict_types=1);

namespace App\Http\Requests\Order;

use App\Support\DecimalQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class UpsertOrderSettlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('adjustment_note'))) {
            $trimmed = trim($this->input('adjustment_note'));
            $this->merge(['adjustment_note' => $trimmed === '' ? null : $trimmed]);
        }

        if (is_int($this->input('actual_weight_kg')) || is_float($this->input('actual_weight_kg'))) {
            $this->merge(['actual_weight_kg' => (string) $this->input('actual_weight_kg')]);
        } elseif (is_string($this->input('actual_weight_kg'))) {
            $this->merge(['actual_weight_kg' => trim($this->input('actual_weight_kg'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'actual_weight_kg' => ['required', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
            'final_unit_price' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'adjustment_amount' => ['nullable', 'integer', 'min:-999999999999999', 'max:999999999999999'],
            'adjustment_note' => ['nullable', 'string', 'max:500'],
            'weighed_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('actual_weight_kg')) {
                    return;
                }
                $raw = (string) $this->input('actual_weight_kg');
                if (preg_match(DecimalQuantity::FORMAT_REGEX, $raw) === 1 && ! DecimalQuantity::isGreaterThanZero(DecimalQuantity::normalize($raw))) {
                    $validator->errors()->add('actual_weight_kg', 'Khối lượng cân thực tế phải lớn hơn 0.');
                }
            },
        ];
    }

    /**
     * @return array{actual_weight_kg: string, final_unit_price: int, adjustment_amount: int, adjustment_note: ?string, weighed_at: ?string}
     */
    public function payload(): array
    {
        $validated = $this->validated();

        return [
            'actual_weight_kg' => DecimalQuantity::normalize((string) $validated['actual_weight_kg']),
            'final_unit_price' => (int) $validated['final_unit_price'],
            'adjustment_amount' => isset($validated['adjustment_amount']) ? (int) $validated['adjustment_amount'] : 0,
            'adjustment_note' => isset($validated['adjustment_note']) ? (string) $validated['adjustment_note'] : null,
            'weighed_at' => isset($validated['weighed_at']) ? (string) $validated['weighed_at'] : null,
        ];
    }
}
