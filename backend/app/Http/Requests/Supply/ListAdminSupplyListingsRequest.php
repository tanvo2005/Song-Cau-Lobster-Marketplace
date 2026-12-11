<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\ListAdminSupplyListingsFilterData;
use App\Enums\SupplyListingStatus;
use App\Services\Supply\AdminSupplyListingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListAdminSupplyListingsRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::in([...SupplyListingStatus::values(), 'all'])],
            'farm_id' => ['nullable', 'integer', 'min:1'],
            'species_id' => ['nullable', 'integer', 'min:1'],
            'area_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.AdminSupplyListingService::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function toFilter(): ListAdminSupplyListingsFilterData
    {
        $statusValue = $this->validated('status');
        $farmIdValue = $this->validated('farm_id');
        $speciesIdValue = $this->validated('species_id');
        $areaIdValue = $this->validated('area_id');
        $perPageValue = $this->validated('per_page');

        if (! is_string($statusValue) || $statusValue === '') {
            $status = SupplyListingStatus::PendingReview;
        } elseif ($statusValue === 'all') {
            $status = null;
        } else {
            $status = SupplyListingStatus::from($statusValue);
        }

        return new ListAdminSupplyListingsFilterData(
            status: $status,
            farmId: is_numeric($farmIdValue) ? (int) $farmIdValue : null,
            speciesId: is_numeric($speciesIdValue) ? (int) $speciesIdValue : null,
            areaId: is_numeric($areaIdValue) ? (int) $areaIdValue : null,
            perPage: is_numeric($perPageValue) ? (int) $perPageValue : AdminSupplyListingService::DEFAULT_PER_PAGE,
        );
    }
}
