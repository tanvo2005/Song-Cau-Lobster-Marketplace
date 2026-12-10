<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Data\Auth\LoginUserData;
use Illuminate\Foundation\Http\FormRequest;

final class LoginRequest extends FormRequest
{
    public const MAX_REQUESTS_PER_MINUTE = 5;

    private const MAX_EMAIL_LENGTH = 190;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => strtolower(trim($this->string('email')->toString())),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:'.self::MAX_EMAIL_LENGTH],
            'password' => ['required', 'string'],
        ];
    }

    public function toData(): LoginUserData
    {
        $validated = $this->validated();

        return new LoginUserData(
            email: $validated['email'],
            password: $validated['password'],
        );
    }
}
