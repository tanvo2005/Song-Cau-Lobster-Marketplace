<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\ModerateSupplyListingData;
use Illuminate\Foundation\Http\FormRequest;

final class RequiredModerationReasonRequest extends FormRequest
{
    private const MIN_REASON_LENGTH = 5;

    private const MAX_REASON_LENGTH = 500;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('reason') && is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->string('reason')->toString())]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:'.self::MIN_REASON_LENGTH, 'max:'.self::MAX_REASON_LENGTH],
        ];
    }

    public function toData(): ModerateSupplyListingData
    {
        return new ModerateSupplyListingData(
            reason: (string) $this->validated('reason'),
            ipAddress: $this->ip(),
        );
    }
}
