<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\UpdateSupplyListingData;
use App\Enums\RaftStatus;
use App\Models\SupplyListing;
use App\Models\User;
use App\Support\DecimalQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateSupplyListingRequest extends FormRequest
{
    private const MIN_TITLE_LENGTH = 5;

    private const MAX_TITLE_LENGTH = 200;

    private const MAX_DESCRIPTION_LENGTH = 5000;

    private const MAX_REFERENCE_PRICE = 999999999999999;

    /**
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'raft_id',
        'species_id',
        'size_grade_id',
        'title',
        'description',
        'reference_price',
        'expected_quantity_kg',
        'available_quantity_kg',
        'expected_harvest_date',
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

        if ($this->exists('title') && is_string($this->input('title'))) {
            $input['title'] = trim($this->string('title')->toString());
        }

        if ($this->exists('description') && is_string($this->input('description'))) {
            $trimmed = trim($this->string('description')->toString());
            $input['description'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->exists('expected_harvest_date') && is_string($this->input('expected_harvest_date'))) {
            $trimmed = trim($this->string('expected_harvest_date')->toString());
            $input['expected_harvest_date'] = $trimmed === '' ? null : $trimmed;
        }

        foreach (['expected_quantity_kg', 'available_quantity_kg'] as $qtyField) {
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
        $listing = $this->route('listing');
        $raftRules = ['sometimes', 'nullable', 'integer', 'min:1'];

        if ($listing instanceof SupplyListing) {
            $raftRules[] = Rule::exists('rafts', 'id')
                ->where('farm_id', $listing->farm_id)
                ->where('status', RaftStatus::Active->value)
                ->whereNull('deleted_at');
        }

        return [
            'raft_id' => $raftRules,
            'species_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('lobster_species', 'id')->where('is_active', true),
            ],
            'size_grade_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('size_grades', 'id')->where('is_active', true),
            ],
            'title' => ['sometimes', 'required', 'string', 'min:'.self::MIN_TITLE_LENGTH, 'max:'.self::MAX_TITLE_LENGTH],
            'description' => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_DESCRIPTION_LENGTH],
            'reference_price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.self::MAX_REFERENCE_PRICE],
            'expected_quantity_kg' => ['sometimes', 'required', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
            'available_quantity_kg' => ['sometimes', 'required', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
            'expected_harvest_date' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasEditableInput()) {
                $validator->errors()->add('listing', __('supply.update_empty'));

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

    public function toData(): UpdateSupplyListingData
    {
        $validated = $this->validated();
        $fields = array_intersect_key($validated, array_flip(self::EDITABLE_FIELDS));

        if (array_key_exists('raft_id', $fields)) {
            $fields['raft_id'] = $fields['raft_id'] === null ? null : (int) $fields['raft_id'];
        }

        if (isset($fields['species_id'])) {
            $fields['species_id'] = (int) $fields['species_id'];
        }

        if (isset($fields['size_grade_id'])) {
            $fields['size_grade_id'] = (int) $fields['size_grade_id'];
        }

        if (array_key_exists('reference_price', $fields)) {
            $fields['reference_price'] = $fields['reference_price'] === null ? null : (int) $fields['reference_price'];
        }

        if (isset($fields['expected_quantity_kg'])) {
            $fields['expected_quantity_kg'] = DecimalQuantity::normalize((string) $fields['expected_quantity_kg']);
        }

        if (isset($fields['available_quantity_kg'])) {
            $fields['available_quantity_kg'] = DecimalQuantity::normalize((string) $fields['available_quantity_kg']);
        }

        return new UpdateSupplyListingData($fields);
    }

    private function hasEditableInput(): bool
    {
        return array_intersect(array_keys($this->all()), self::EDITABLE_FIELDS) !== [];
    }
}
