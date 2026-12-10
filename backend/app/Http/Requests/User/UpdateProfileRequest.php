<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Data\User\UpdateProfileData;
use App\Enums\RoleCode;
use App\Models\User;
use App\Support\VietnamesePhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class UpdateProfileRequest extends FormRequest
{
    private const MIN_FULL_NAME_LENGTH = 2;

    private const MAX_FULL_NAME_LENGTH = 120;

    private const MAX_BUSINESS_NAME_LENGTH = 160;

    private const MAX_ADDRESS_LENGTH = 255;

    private const MAX_NOTE_LENGTH = 500;

    private const USER_FIELDS = ['full_name', 'phone'];

    private const TRADER_PROFILE_FIELDS = ['business_name', 'address', 'note'];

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

        if (is_string($this->input('phone'))) {
            $phone = VietnamesePhoneNumber::normalize($this->string('phone')->toString());

            if ($phone !== null) {
                $input['phone'] = $phone;
            }
        }

        $this->merge($input);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'full_name' => [
                'sometimes',
                'required',
                'string',
                'min:'.self::MIN_FULL_NAME_LENGTH,
                'max:'.self::MAX_FULL_NAME_LENGTH,
            ],
            'phone' => [
                'sometimes',
                'required',
                'string',
                VietnamesePhoneNumber::validationRule(),
            ],
        ];

        if ($this->canUpdateTraderProfile()) {
            $rules += [
                'business_name' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:'.self::MAX_BUSINESS_NAME_LENGTH,
                ],
                'address' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:'.self::MAX_ADDRESS_LENGTH,
                ],
                'note' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:'.self::MAX_NOTE_LENGTH,
                ],
            ];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->hasEditableInput()) {
                return;
            }

            $validator->errors()->add(
                'profile',
                __('validation.profile_update_empty')
            );
        });
    }

    public function toData(): UpdateProfileData
    {
        $validated = $this->validated();

        return new UpdateProfileData(
            userFields: array_intersect_key($validated, array_flip(self::USER_FIELDS)),
            traderProfileFields: array_intersect_key(
                $validated,
                array_flip(self::TRADER_PROFILE_FIELDS)
            ),
        );
    }

    private function canUpdateTraderProfile(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasRole(RoleCode::Trader);
    }

    private function hasEditableInput(): bool
    {
        $allowedFields = self::USER_FIELDS;

        if ($this->canUpdateTraderProfile()) {
            $allowedFields = array_merge($allowedFields, self::TRADER_PROFILE_FIELDS);
        }

        return array_intersect(array_keys($this->all()), $allowedFields) !== [];
    }
}
