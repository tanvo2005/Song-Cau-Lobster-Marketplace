<?php

declare(strict_types=1);

namespace App\Http\Requests\Verification;

use App\Services\Verification\VerificationService;
use Illuminate\Foundation\Http\FormRequest;

final class ListVerificationHistoryRequest extends FormRequest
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
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.VerificationService::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function perPage(): int
    {
        $perPage = $this->validated('per_page');

        return is_numeric($perPage) ? (int) $perPage : VerificationService::DEFAULT_PER_PAGE;
    }
}
