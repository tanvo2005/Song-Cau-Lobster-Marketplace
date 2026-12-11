<?php

declare(strict_types=1);

namespace App\Http\Requests\Farm;

use App\Data\Farm\UpdateFarmData;
use App\Models\User;
use App\Support\VietnamesePhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateFarmRequest extends FormRequest
{
    private const MIN_NAME_LENGTH = 2;

    private const MAX_NAME_LENGTH = 160;

    private const MIN_REPRESENTATIVE_LENGTH = 2;

    private const MAX_REPRESENTATIVE_LENGTH = 120;

    private const MIN_ADDRESS_LENGTH = 5;

    private const MAX_ADDRESS_LENGTH = 255;

    private const MAX_DESCRIPTION_LENGTH = 2000;

    private const EDITABLE_FIELDS = [
        'name',
        'representative_name',
        'phone',
        'address',
        'area_id',
        'description',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        foreach (['name', 'representative_name', 'address'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $input[$field] = trim($this->string($field)->toString());
            }
        }

        if ($this->exists('phone') && is_string($this->input('phone'))) {
            $phone = VietnamesePhoneNumber::normalize($this->string('phone')->toString());

            if ($phone !== null) {
                $input['phone'] = $phone;
            }
        }

        if ($this->exists('description') && is_string($this->input('description'))) {
            $trimmed = trim($this->string('description')->toString());
            $input['description'] = $trimmed === '' ? null : $trimmed;
        }

        if ($input !== []) {
            $this->merge($input);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:'.self::MIN_NAME_LENGTH, 'max:'.self::MAX_NAME_LENGTH],
            'representative_name' => [
                'sometimes',
                'required',
                'string',
                'min:'.self::MIN_REPRESENTATIVE_LENGTH,
                'max:'.self::MAX_REPRESENTATIVE_LENGTH,
            ],
            'phone' => ['sometimes', 'required', 'string', VietnamesePhoneNumber::validationRule()],
            'address' => [
                'sometimes',
                'required',
                'string',
                'min:'.self::MIN_ADDRESS_LENGTH,
                'max:'.self::MAX_ADDRESS_LENGTH,
            ],
            'area_id' => ['sometimes', 'required', 'integer', Rule::exists('areas', 'id')->where('is_active', true)],
            'description' => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_DESCRIPTION_LENGTH],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->hasEditableInput()) {
                return;
            }

            $validator->errors()->add('farm', __('farm.update_empty'));
        });
    }

    public function toData(): UpdateFarmData
    {
        $validated = $this->validated();
        $fields = array_intersect_key($validated, array_flip(self::EDITABLE_FIELDS));

        if (isset($fields['area_id'])) {
            $fields['area_id'] = (int) $fields['area_id'];
        }

        $user = $this->user();

        return new UpdateFarmData(
            fields: $fields,
            actorUserId: $user instanceof User ? $user->id : null,
            ipAddress: $this->ip(),
        );
    }

    private function hasEditableInput(): bool
    {
        return array_intersect(array_keys($this->all()), self::EDITABLE_FIELDS) !== [];
    }
}
