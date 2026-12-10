<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Data\Auth\RegisterUserData;
use App\Enums\RoleCode;
use App\Support\VietnamesePhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class RegisterRequest extends FormRequest
{
    public const MAX_REQUESTS_PER_MINUTE = 10;

    private const MIN_FULL_NAME_LENGTH = 2;

    private const MAX_FULL_NAME_LENGTH = 120;

    private const MAX_EMAIL_LENGTH = 190;

    private const MIN_PASSWORD_LENGTH = 8;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        if (is_string($this->input('full_name'))) {
            $input['full_name'] = trim($this->string('full_name')->toString());
        }

        if (is_string($this->input('email'))) {
            $input['email'] = strtolower(trim($this->string('email')->toString()));
        }

        if (is_string($this->input('phone'))) {
            $phone = VietnamesePhoneNumber::normalize($this->string('phone')->toString());

            if ($phone !== null) {
                $input['phone'] = $phone;
            }
        }

        if (is_string($this->input('role'))) {
            $input['role'] = strtoupper(trim($this->string('role')->toString()));
        }

        $this->merge($input);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'full_name' => [
                'required',
                'string',
                'min:'.self::MIN_FULL_NAME_LENGTH,
                'max:'.self::MAX_FULL_NAME_LENGTH,
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:'.self::MAX_EMAIL_LENGTH,
                Rule::unique('users', 'email'),
            ],
            'phone' => [
                'required',
                'string',
                VietnamesePhoneNumber::validationRule(),
            ],
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(self::MIN_PASSWORD_LENGTH)->letters()->numbers(),
            ],
            'role' => [
                'required',
                Rule::in(array_map(
                    static fn (RoleCode $roleCode): string => $roleCode->value,
                    RoleCode::selfRegistrable()
                )),
            ],
        ];
    }

    public function toData(): RegisterUserData
    {
        $validated = $this->validated();

        return new RegisterUserData(
            fullName: $validated['full_name'],
            email: $validated['email'],
            phone: $validated['phone'],
            password: $validated['password'],
            roleCode: RoleCode::from($validated['role']),
        );
    }
}
