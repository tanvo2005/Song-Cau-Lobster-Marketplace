<?php

declare(strict_types=1);

namespace App\Http\Requests\Verification;

use App\Data\Verification\ReviewVerificationData;
use Illuminate\Foundation\Http\FormRequest;

final class RejectVerificationRequest extends FormRequest
{
    private const MIN_NOTE_LENGTH = 5;

    private const MAX_NOTE_LENGTH = 500;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('review_note') && is_string($this->input('review_note'))) {
            $this->merge(['review_note' => trim($this->string('review_note')->toString())]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'review_note' => ['required', 'string', 'min:'.self::MIN_NOTE_LENGTH, 'max:'.self::MAX_NOTE_LENGTH],
        ];
    }

    public function toData(): ReviewVerificationData
    {
        return new ReviewVerificationData(
            reviewNote: (string) $this->validated('review_note'),
            ipAddress: $this->ip(),
        );
    }
}
