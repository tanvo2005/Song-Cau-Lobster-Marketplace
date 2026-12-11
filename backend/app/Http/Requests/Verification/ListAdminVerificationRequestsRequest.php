<?php

declare(strict_types=1);

namespace App\Http\Requests\Verification;

use App\Data\Verification\ListAdminVerificationFilterData;
use App\Enums\VerificationRequestStatus;
use App\Services\Verification\VerificationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListAdminVerificationRequestsRequest extends FormRequest
{
    private const ALLOWED_STATUSES = ['pending', 'approved', 'rejected', 'all'];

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
            'status' => ['nullable', 'string', Rule::in(self::ALLOWED_STATUSES)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.VerificationService::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function toFilter(): ListAdminVerificationFilterData
    {
        $statusValue = $this->validated('status');
        $perPageValue = $this->validated('per_page');

        if (! is_string($statusValue) || $statusValue === '') {
            $status = VerificationRequestStatus::Pending;
        } elseif ($statusValue === 'all') {
            $status = null;
        } else {
            $status = VerificationRequestStatus::from($statusValue);
        }

        return new ListAdminVerificationFilterData(
            status: $status,
            perPage: is_numeric($perPageValue) ? (int) $perPageValue : VerificationService::DEFAULT_PER_PAGE,
        );
    }
}
