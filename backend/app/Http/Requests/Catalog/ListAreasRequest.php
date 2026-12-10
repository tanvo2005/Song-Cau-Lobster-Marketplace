<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Data\Catalog\AreaFilterData;
use App\Enums\AreaLevel;
use App\Services\Catalog\CatalogService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListAreasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'level' => ['nullable', 'string', Rule::in(AreaLevel::values())],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.CatalogService::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function toFilter(): AreaFilterData
    {
        $levelValue = $this->validated('level');
        $parentIdValue = $this->validated('parent_id');
        $perPageValue = $this->validated('per_page');

        return new AreaFilterData(
            level: is_string($levelValue) && $levelValue !== '' ? AreaLevel::from($levelValue) : null,
            parentId: is_numeric($parentIdValue) ? (int) $parentIdValue : null,
            perPage: is_numeric($perPageValue) ? (int) $perPageValue : CatalogService::DEFAULT_PER_PAGE,
        );
    }
}
