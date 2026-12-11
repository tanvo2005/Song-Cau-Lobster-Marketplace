<?php

declare(strict_types=1);

namespace App\Http\Requests\Verification;

use App\Data\Verification\ReviewVerificationData;
use Illuminate\Foundation\Http\FormRequest;

final class ApproveVerificationRequest extends FormRequest
{
    private const MAX_NOTE_LENGTH = 500;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('review_note') && is_string($this->input('review_note'))) {
            $trimmed = trim($this->string('review_note')->toString());
            $this->merge(['review_note' => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'review_note' => ['nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ];
    }

    public function toData(): ReviewVerificationData
    {
        $note = $this->validated('review_note');

        return new ReviewVerificationData(
            reviewNote: is_string($note) ? $note : null,
            ipAddress: $this->ip(),
        );
    }
}
