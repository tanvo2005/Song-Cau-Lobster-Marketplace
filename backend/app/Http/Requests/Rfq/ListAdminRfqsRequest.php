<?php

declare(strict_types=1);

namespace App\Http\Requests\Rfq;

use App\Data\Rfq\ListAdminRfqsFilterData;
use App\Enums\RfqStatus;
use App\Services\Rfq\AdminRfqService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class ListAdminRfqsRequest extends FormRequest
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
            'code' => ['nullable', 'string', 'max:50'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.AdminRfqService::MAX_PER_PAGE],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('status')) {
                return;
            }

            $rawStatus = $this->input('status');
            if ($rawStatus === null || ! is_string($rawStatus) || trim($rawStatus) === '') {
                return;
            }

            if ($this->parseStatuses($rawStatus) === null) {
                $validator->errors()->add('status', __('rfq.invalid_status_filter'));
            }
        });
    }

    public function toFilter(): ListAdminRfqsFilterData
    {
        $rawStatus = $this->validated('status');
        $rawCode = $this->validated('code');
        $dateFrom = $this->validated('date_from');
        $dateTo = $this->validated('date_to');
        $perPage = $this->validated('per_page');

        $statuses = [];
        if (is_string($rawStatus) && trim($rawStatus) !== '') {
            $statuses = $this->parseStatuses($rawStatus) ?? [];
        }

        $trimmedCode = is_string($rawCode) ? trim($rawCode) : '';

        return new ListAdminRfqsFilterData(
            statuses: $statuses,
            code: $trimmedCode !== '' ? $trimmedCode : null,
            dateFrom: is_string($dateFrom) && $dateFrom !== '' ? $dateFrom : null,
            dateTo: is_string($dateTo) && $dateTo !== '' ? $dateTo : null,
            perPage: is_numeric($perPage) ? (int) $perPage : AdminRfqService::DEFAULT_PER_PAGE,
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
