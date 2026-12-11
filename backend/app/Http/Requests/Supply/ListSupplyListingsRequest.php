<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\ListSupplyListingsFilterData;
use App\Enums\SupplyListingStatus;
use App\Services\Supply\SupplyListingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListSupplyListingsRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::in(SupplyListingStatus::values())],
            'species_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.SupplyListingService::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function toFilter(): ListSupplyListingsFilterData
    {
        $statusValue = $this->validated('status');
        $speciesIdValue = $this->validated('species_id');
        $perPageValue = $this->validated('per_page');

        return new ListSupplyListingsFilterData(
            status: is_string($statusValue) && $statusValue !== '' ? SupplyListingStatus::from($statusValue) : null,
            speciesId: is_numeric($speciesIdValue) ? (int) $speciesIdValue : null,
            perPage: is_numeric($perPageValue) ? (int) $perPageValue : SupplyListingService::DEFAULT_PER_PAGE,
        );
    }
}
