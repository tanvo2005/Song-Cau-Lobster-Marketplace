<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\PublicSupplyFilterData;
use App\Enums\PublicSupplySort;
use App\Services\Supply\PublicSupplyQueryService;
use App\Support\DecimalQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class PublicSupplyListingFilterRequest extends FormRequest
{
    private const MAX_KEYWORD_LENGTH = 100;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['q', 'min_qty', 'max_qty', 'sort'] as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $raw = $this->input($field);
            if (is_string($raw)) {
                $trimmed = trim($raw);
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            } elseif (is_int($raw)) {
                $normalized[$field] = (string) $raw;
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:'.self::MAX_KEYWORD_LENGTH],
            'species_id' => ['nullable', 'integer', 'min:1'],
            'size_grade_id' => ['nullable', 'integer', 'min:1'],
            'area_id' => ['nullable', 'integer', 'min:1'],
            'min_qty' => ['nullable', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
            'max_qty' => ['nullable', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
            'sort' => ['nullable', 'string', Rule::in(PublicSupplySort::values())],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.PublicSupplyQueryService::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('min_qty') || $validator->errors()->has('max_qty')) {
                return;
            }

            $minRaw = $this->input('min_qty');
            $maxRaw = $this->input('max_qty');

            if (! is_string($minRaw) || ! is_string($maxRaw)) {
                return;
            }

            $minNormalized = DecimalQuantity::normalize($minRaw);
            $maxNormalized = DecimalQuantity::normalize($maxRaw);

            if (DecimalQuantity::compare($maxNormalized, $minNormalized) === -1) {
                $validator->errors()->add(
                    'max_qty',
                    'Số lượng tối đa phải lớn hơn hoặc bằng số lượng tối thiểu.'
                );
            }
        });
    }

    public function toFilter(): PublicSupplyFilterData
    {
        $keyword = $this->validated('q');
        $speciesId = $this->validated('species_id');
        $sizeGradeId = $this->validated('size_grade_id');
        $areaId = $this->validated('area_id');
        $minQty = $this->validated('min_qty');
        $maxQty = $this->validated('max_qty');
        $sort = $this->validated('sort');
        $perPage = $this->validated('per_page');

        return new PublicSupplyFilterData(
            keyword: is_string($keyword) && $keyword !== '' ? $keyword : null,
            speciesId: is_numeric($speciesId) ? (int) $speciesId : null,
            sizeGradeId: is_numeric($sizeGradeId) ? (int) $sizeGradeId : null,
            areaId: is_numeric($areaId) ? (int) $areaId : null,
            minQty: is_string($minQty) && $minQty !== '' ? DecimalQuantity::normalize($minQty) : null,
            maxQty: is_string($maxQty) && $maxQty !== '' ? DecimalQuantity::normalize($maxQty) : null,
            sort: is_string($sort) && $sort !== '' ? PublicSupplySort::from($sort) : PublicSupplySort::Newest,
            perPage: is_numeric($perPage) ? (int) $perPage : PublicSupplyQueryService::DEFAULT_PER_PAGE,
        );
    }
}
