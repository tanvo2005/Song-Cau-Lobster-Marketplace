<?php

declare(strict_types=1);

namespace App\Http\Requests\Rfq;

use Illuminate\Foundation\Http\FormRequest;

final class RejectRfqOrQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge([
                'reason' => trim($this->input('reason')),
            ]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reason' => 'lý do từ chối',
        ];
    }

    public function trimmedReason(): string
    {
        /** @var string $reason */
        $reason = $this->validated('reason');

        return trim($reason);
    }
}
