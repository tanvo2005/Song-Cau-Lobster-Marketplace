<?php

declare(strict_types=1);

namespace App\Http\Requests\Raft;

use App\Data\Raft\ListRaftsFilterData;
use App\Enums\RaftStatus;
use App\Services\Raft\RaftService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListRaftsRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::in(RaftStatus::values())],
            'area_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.RaftService::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function toFilter(): ListRaftsFilterData
    {
        $statusValue = $this->validated('status');
        $areaIdValue = $this->validated('area_id');
        $perPageValue = $this->validated('per_page');

        return new ListRaftsFilterData(
            status: is_string($statusValue) && $statusValue !== '' ? RaftStatus::from($statusValue) : null,
            areaId: is_numeric($areaIdValue) ? (int) $areaIdValue : null,
            perPage: is_numeric($perPageValue) ? (int) $perPageValue : RaftService::DEFAULT_PER_PAGE,
        );
    }
}
