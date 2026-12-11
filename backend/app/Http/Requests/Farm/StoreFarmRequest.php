<?php

declare(strict_types=1);

namespace App\Http\Requests\Farm;

use App\Data\Farm\CreateFarmData;
use App\Support\VietnamesePhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreFarmRequest extends FormRequest
{
    private const MIN_NAME_LENGTH = 2;

    private const MAX_NAME_LENGTH = 160;

    private const MIN_REPRESENTATIVE_LENGTH = 2;

    private const MAX_REPRESENTATIVE_LENGTH = 120;

    private const MIN_ADDRESS_LENGTH = 5;

    private const MAX_ADDRESS_LENGTH = 255;

    private const MAX_DESCRIPTION_LENGTH = 2000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        foreach (['name', 'representative_name', 'address'] as $field) {
            if (is_string($this->input($field))) {
                $input[$field] = trim($this->string($field)->toString());
            }
        }

        if (is_string($this->input('phone'))) {
            $phone = VietnamesePhoneNumber::normalize($this->string('phone')->toString());

            if ($phone !== null) {
                $input['phone'] = $phone;
            }
        }

        if ($this->exists('description') && is_string($this->input('description'))) {
            $trimmed = trim($this->string('description')->toString());
            $input['description'] = $trimmed === '' ? null : $trimmed;
        }

        $this->merge($input);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:'.self::MIN_NAME_LENGTH, 'max:'.self::MAX_NAME_LENGTH],
            'representative_name' => [
                'required',
                'string',
                'min:'.self::MIN_REPRESENTATIVE_LENGTH,
                'max:'.self::MAX_REPRESENTATIVE_LENGTH,
            ],
            'phone' => ['required', 'string', VietnamesePhoneNumber::validationRule()],
            'address' => ['required', 'string', 'min:'.self::MIN_ADDRESS_LENGTH, 'max:'.self::MAX_ADDRESS_LENGTH],
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')->where('is_active', true)],
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION_LENGTH],
        ];
    }

    public function toData(): CreateFarmData
    {
        $validated = $this->validated();

        return new CreateFarmData(
            name: (string) $validated['name'],
            representativeName: (string) $validated['representative_name'],
            phone: (string) $validated['phone'],
            address: (string) $validated['address'],
            areaId: (int) $validated['area_id'],
            description: isset($validated['description']) ? (string) $validated['description'] : null,
        );
    }
}
