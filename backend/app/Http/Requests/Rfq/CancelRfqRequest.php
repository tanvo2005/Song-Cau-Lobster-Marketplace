<?php

declare(strict_types=1);

namespace App\Http\Requests\Rfq;

use Illuminate\Foundation\Http\FormRequest;

final class CancelRfqRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $trimmed = trim($this->input('reason'));
            $this->merge([
                'reason' => $trimmed === '' ? null : $trimmed,
            ]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reason' => 'lý do hủy',
        ];
    }

    public function trimmedReason(): ?string
    {
        $reason = $this->validated('reason');
        if (! is_string($reason)) {
            return null;
        }

        $trimmed = trim($reason);

        return $trimmed === '' ? null : $trimmed;
    }
}
