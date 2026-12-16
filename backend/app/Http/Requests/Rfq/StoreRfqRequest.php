<?php

declare(strict_types=1);

namespace App\Http\Requests\Rfq;

use App\Data\Rfq\CreateRfqData;
use App\Support\DecimalQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreRfqRequest extends FormRequest
{
    private const MAX_NOTE_LENGTH = 1000;

    private const MAX_TARGET_UNIT_PRICE = 999999999999999;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        if ($this->exists('note') && is_string($this->input('note'))) {
            $trimmed = trim($this->string('note')->toString());
            $input['note'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->exists('needed_by_date') && is_string($this->input('needed_by_date'))) {
            $trimmed = trim($this->string('needed_by_date')->toString());
            $input['needed_by_date'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->exists('requested_quantity_kg')) {
            $raw = $this->input('requested_quantity_kg');
            if (is_string($raw)) {
                $input['requested_quantity_kg'] = trim($raw);
            } elseif (is_int($raw)) {
                $input['requested_quantity_kg'] = (string) $raw;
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
            'listing_id' => ['required', 'integer', 'min:1'],
            'requested_quantity_kg' => ['required', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
            'size_grade_id' => [
                'nullable',
                'integer',
                'min:1',
                Rule::exists('size_grades', 'id')->where('is_active', true),
            ],
            'target_unit_price' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_TARGET_UNIT_PRICE],
            'needed_by_date' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('requested_quantity_kg')) {
                return;
            }

            $qtyRaw = $this->input('requested_quantity_kg');
            if (! is_string($qtyRaw) || preg_match(DecimalQuantity::FORMAT_REGEX, $qtyRaw) !== 1) {
                return;
            }

            $normalized = DecimalQuantity::normalize($qtyRaw);
            if (! DecimalQuantity::isGreaterThanZero($normalized)) {
                $validator->errors()->add('requested_quantity_kg', __('rfq.quantity_must_be_positive'));
            }
        });
    }

    public function toData(): CreateRfqData
    {
        $validated = $this->validated();

        return new CreateRfqData(
            listingId: (int) $validated['listing_id'],
            requestedQuantityKg: DecimalQuantity::normalize((string) $validated['requested_quantity_kg']),
            sizeGradeId: isset($validated['size_grade_id']) ? (int) $validated['size_grade_id'] : null,
            targetUnitPrice: isset($validated['target_unit_price']) ? (int) $validated['target_unit_price'] : null,
            neededByDate: isset($validated['needed_by_date']) ? (string) $validated['needed_by_date'] : null,
            note: isset($validated['note']) ? (string) $validated['note'] : null,
        );
    }
}
