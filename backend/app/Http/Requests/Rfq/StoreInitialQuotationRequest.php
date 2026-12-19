<?php

declare(strict_types=1);

namespace App\Http\Requests\Rfq;

use App\Data\Rfq\SubmitQuotationData;
use App\Support\DecimalQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class StoreInitialQuotationRequest extends FormRequest
{
    private const MAX_UNIT_PRICE = 999999999999999;

    private const MAX_TERMS_LENGTH = 500;

    private const MAX_NOTE_LENGTH = 1000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        foreach (['delivery_terms', 'payment_terms', 'delivery_date', 'note'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $trimmed = trim($this->string($field)->toString());
                $input[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($this->exists('quantity_kg')) {
            $raw = $this->input('quantity_kg');
            if (is_string($raw)) {
                $input['quantity_kg'] = trim($raw);
            } elseif (is_int($raw)) {
                $input['quantity_kg'] = (string) $raw;
            }
        }

        if ($input !== []) {
            $this->merge($input);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $today = now()->toDateString();

        return [
            'unit_price' => ['required', 'integer', 'min:1', 'max:'.self::MAX_UNIT_PRICE],
            'quantity_kg' => ['required', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
            'delivery_terms' => ['nullable', 'string', 'max:'.self::MAX_TERMS_LENGTH],
            'payment_terms' => ['nullable', 'string', 'max:'.self::MAX_TERMS_LENGTH],
            'delivery_date' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('quantity_kg')) {
                return;
            }

            $qtyRaw = $this->input('quantity_kg');
            if (! is_string($qtyRaw) || preg_match(DecimalQuantity::FORMAT_REGEX, $qtyRaw) !== 1) {
                return;
            }

            $normalized = DecimalQuantity::normalize($qtyRaw);
            if (! DecimalQuantity::isGreaterThanZero($normalized)) {
                $validator->errors()->add('quantity_kg', __('rfq.quotation_quantity_must_be_positive'));
            }
        });
    }

    public function toData(): SubmitQuotationData
    {
        $validated = $this->validated();

        return new SubmitQuotationData(
            unitPrice: (int) $validated['unit_price'],
            quantityKg: DecimalQuantity::normalize((string) $validated['quantity_kg']),
            deliveryTerms: isset($validated['delivery_terms']) ? (string) $validated['delivery_terms'] : null,
            paymentTerms: isset($validated['payment_terms']) ? (string) $validated['payment_terms'] : null,
            deliveryDate: isset($validated['delivery_date']) ? (string) $validated['delivery_date'] : null,
            note: isset($validated['note']) ? (string) $validated['note'] : null,
        );
    }
}
