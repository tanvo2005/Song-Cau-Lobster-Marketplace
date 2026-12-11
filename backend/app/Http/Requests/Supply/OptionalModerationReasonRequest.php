<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\ModerateSupplyListingData;
use Illuminate\Foundation\Http\FormRequest;

final class OptionalModerationReasonRequest extends FormRequest
{
    private const MAX_REASON_LENGTH = 500;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('reason') && is_string($this->input('reason'))) {
            $trimmed = trim($this->string('reason')->toString());
            $this->merge(['reason' => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:'.self::MAX_REASON_LENGTH],
        ];
    }

    public function toData(): ModerateSupplyListingData
    {
        $reason = $this->validated('reason');

        return new ModerateSupplyListingData(
            reason: is_string($reason) ? $reason : null,
            ipAddress: $this->ip(),
        );
    }
}
