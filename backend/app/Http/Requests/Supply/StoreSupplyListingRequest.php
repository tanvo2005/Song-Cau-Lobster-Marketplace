<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\CreateSupplyListingData;
use App\Enums\RaftStatus;
use App\Models\Farm;
use App\Models\User;
use App\Support\DecimalQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreSupplyListingRequest extends FormRequest
{
    private const MIN_TITLE_LENGTH = 5;

    private const MAX_TITLE_LENGTH = 200;

    private const MAX_DESCRIPTION_LENGTH = 5000;

    private const MAX_REFERENCE_PRICE = 999999999999999;

    public function authorize(): bool
    {
        return true;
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
        $raftRules = ['nullable', 'integer', 'min:1'];

        $user = $this->user();
        if ($user instanceof User) {
            $farmId = Farm::query()->where('owner_user_id', $user->id)->value('id');
            if ($farmId !== null) {
                $raftRules[] = Rule::exists('rafts', 'id')
                    ->where('farm_id', (int) $farmId)
                    ->where('status', RaftStatus::Active->value)
                    ->whereNull('deleted_at');
            }
        }

        return [
            'raft_id' => $raftRules,
            'species_id' => [
                'required',
                'integer',
                Rule::exists('lobster_species', 'id')->where('is_active', true),
            ],
            'size_grade_id' => [
                'required',
                'integer',
                Rule::exists('size_grades', 'id')->where('is_active', true),
            ],
            'title' => ['required', 'string', 'min:'.self::MIN_TITLE_LENGTH, 'max:'.self::MAX_TITLE_LENGTH],
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION_LENGTH],
            'reference_price' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_REFERENCE_PRICE],
            'expected_quantity_kg' => ['required', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
            'available_quantity_kg' => ['required', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
            'expected_harvest_date' => ['nullable', 'string', 'date_format:Y-m-d'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('expected_quantity_kg')) {
                return;
            }

            $expectedRaw = $this->input('expected_quantity_kg');
            if (! is_string($expectedRaw) || preg_match(DecimalQuantity::FORMAT_REGEX, $expectedRaw) !== 1) {
                return;
            }

            $expectedNormalized = DecimalQuantity::normalize($expectedRaw);
            if (! DecimalQuantity::isGreaterThanZero($expectedNormalized)) {
                $validator->errors()->add('expected_quantity_kg', __('supply.expected_must_be_positive'));

                return;
            }

            if ($validator->errors()->has('available_quantity_kg')) {
                return;
            }

            $availableRaw = $this->input('available_quantity_kg');
            if (! is_string($availableRaw) || preg_match(DecimalQuantity::FORMAT_REGEX, $availableRaw) !== 1) {
                return;
            }

            $availableNormalized = DecimalQuantity::normalize($availableRaw);
            if (DecimalQuantity::compare($availableNormalized, $expectedNormalized) === 1) {
                $validator->errors()->add('available_quantity_kg', __('supply.available_exceeds_expected'));
            }
        });
    }

    public function toData(): CreateSupplyListingData
    {
        $validated = $this->validated();

        return new CreateSupplyListingData(
            raftId: isset($validated['raft_id']) ? (int) $validated['raft_id'] : null,
            speciesId: (int) $validated['species_id'],
            sizeGradeId: (int) $validated['size_grade_id'],
            title: (string) $validated['title'],
            description: isset($validated['description']) ? (string) $validated['description'] : null,
            referencePrice: isset($validated['reference_price']) ? (int) $validated['reference_price'] : null,
            expectedQuantityKg: DecimalQuantity::normalize((string) $validated['expected_quantity_kg']),
            availableQuantityKg: DecimalQuantity::normalize((string) $validated['available_quantity_kg']),
            expectedHarvestDate: isset($validated['expected_harvest_date']) ? (string) $validated['expected_harvest_date'] : null,
        );
    }
}
