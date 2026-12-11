<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\UpdateSupplyListingQuantityData;
use App\Models\SupplyListing;
use App\Models\User;
use App\Support\DecimalQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

final class UpdateSupplyListingQuantityRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'expected_quantity_kg',
        'available_quantity_kg',
    ];

    public function authorize(): bool
    {
        $user = $this->user();
        $listing = $this->route('listing');

        if (! $user instanceof User || ! $listing instanceof SupplyListing) {
            return false;
        }

        $listing->loadMissing('farm');

        return Gate::forUser($user)->allows('update', $listing);
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        foreach (self::EDITABLE_FIELDS as $qtyField) {
            if (! $this->exists($qtyField)) {
                continue;
            }

            $raw = $this->input($qtyField);
            if (is_string($raw)) {
                $input[$qtyField] = trim($raw);
            } elseif (is_int($raw)) {
                $input[$qtyField] = (string) $raw;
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
        return [
            'expected_quantity_kg' => ['sometimes', 'required', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
            'available_quantity_kg' => ['sometimes', 'required', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_intersect(array_keys($this->all()), self::EDITABLE_FIELDS) === []) {
                $validator->errors()->add('quantity', __('supply.quantity_update_empty'));

                return;
            }

            if ($validator->errors()->has('expected_quantity_kg') || $validator->errors()->has('available_quantity_kg')) {
                return;
            }

            $listing = $this->route('listing');
            if (! $listing instanceof SupplyListing) {
                return;
            }

            $resultingExpected = $this->exists('expected_quantity_kg')
                ? DecimalQuantity::normalize((string) $this->input('expected_quantity_kg'))
                : DecimalQuantity::normalize($listing->expected_quantity_kg);

            if ($this->exists('expected_quantity_kg') && ! DecimalQuantity::isGreaterThanZero($resultingExpected)) {
                $validator->errors()->add('expected_quantity_kg', __('supply.expected_must_be_positive'));

                return;
            }

            $resultingAvailable = $this->exists('available_quantity_kg')
                ? DecimalQuantity::normalize((string) $this->input('available_quantity_kg'))
                : DecimalQuantity::normalize($listing->available_quantity_kg);

            if (DecimalQuantity::compare($resultingAvailable, $resultingExpected) === 1) {
                $validator->errors()->add('available_quantity_kg', __('supply.available_exceeds_expected'));
            }
        });
    }

    public function toData(): UpdateSupplyListingQuantityData
    {
        $validated = $this->validated();

        return new UpdateSupplyListingQuantityData(
            expectedQuantityKg: isset($validated['expected_quantity_kg'])
                ? DecimalQuantity::normalize((string) $validated['expected_quantity_kg'])
                : null,
            availableQuantityKg: isset($validated['available_quantity_kg'])
                ? DecimalQuantity::normalize((string) $validated['available_quantity_kg'])
                : null,
        );
    }
}
