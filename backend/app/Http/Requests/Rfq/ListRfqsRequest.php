<?php

declare(strict_types=1);

namespace App\Http\Requests\Rfq;

use App\Data\Rfq\ListRfqsFilterData;
use App\Enums\RfqStatus;
use App\Services\Rfq\RfqService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class ListRfqsRequest extends FormRequest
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
            'status' => ['nullable', 'string'],
            'listing_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.RfqService::MAX_PER_PAGE],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('status')) {
                return;
            }

            $rawStatus = $this->input('status');
            if ($rawStatus === null || ! is_string($rawStatus)) {
                return;
            }

            if (trim($rawStatus) === '') {
                return;
            }

            $parsed = $this->parseStatuses($rawStatus);
            if ($parsed === null) {
                $validator->errors()->add('status', __('rfq.invalid_status_filter'));
            }
        });
    }

    public function toFilter(): ListRfqsFilterData
    {
        $rawStatus = $this->validated('status');
        $listingIdValue = $this->validated('listing_id');
        $perPageValue = $this->validated('per_page');

        $statuses = [];
        if (is_string($rawStatus) && trim($rawStatus) !== '') {
            $statuses = $this->parseStatuses($rawStatus) ?? [];
        }

        return new ListRfqsFilterData(
            statuses: $statuses,
            listingId: is_numeric($listingIdValue) ? (int) $listingIdValue : null,
            perPage: is_numeric($perPageValue) ? (int) $perPageValue : RfqService::DEFAULT_PER_PAGE,
        );
    }

    /**
     * @return list<RfqStatus>|null
     */
    private function parseStatuses(string $raw): ?array
    {
        $parts = explode(',', $raw);
        $validValues = RfqStatus::values();
        $seen = [];
        $statuses = [];

        foreach ($parts as $part) {
            $token = trim($part);
            if ($token === '' || ! in_array($token, $validValues, true)) {
                return null;
            }

            if (! isset($seen[$token])) {
                $seen[$token] = true;
                $statuses[] = RfqStatus::from($token);
            }
        }

        return $statuses;
    }
}
