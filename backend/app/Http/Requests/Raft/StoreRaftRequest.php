<?php

declare(strict_types=1);

namespace App\Http\Requests\Raft;

use App\Data\Raft\CreateRaftData;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreRaftRequest extends FormRequest
{
    private const MIN_CODE_LENGTH = 1;

    private const MAX_CODE_LENGTH = 30;

    private const CODE_PATTERN = '/^[A-Z0-9\/_-]+$/';

    private const MAX_NAME_LENGTH = 120;

    private const MAX_NOTE_LENGTH = 500;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        if (is_string($this->input('code'))) {
            $input['code'] = strtoupper(trim($this->string('code')->toString()));
        }

        foreach (['name', 'note'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $trimmed = trim($this->string($field)->toString());
                $input[$field] = $trimmed === '' ? null : $trimmed;
            }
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
        $codeRules = [
            'required',
            'string',
            'min:'.self::MIN_CODE_LENGTH,
            'max:'.self::MAX_CODE_LENGTH,
            'regex:'.self::CODE_PATTERN,
        ];

        $ownedFarmId = $this->ownedFarmId();
        if ($ownedFarmId !== null) {
            $codeRules[] = Rule::unique('rafts', 'code')->where('farm_id', $ownedFarmId);
        }

        return [
            'code' => $codeRules,
            'name' => ['nullable', 'string', 'max:'.self::MAX_NAME_LENGTH],
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')->where('is_active', true)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('latitude') || $validator->errors()->has('longitude')) {
                return;
            }

            $hasLat = $this->hasCoordinateValue($this->input('latitude'));
            $hasLng = $this->hasCoordinateValue($this->input('longitude'));

            if ($hasLat && ! $hasLng) {
                $validator->errors()->add('longitude', __('raft.coordinate_pair_required'));
            } elseif (! $hasLat && $hasLng) {
                $validator->errors()->add('latitude', __('raft.coordinate_pair_required'));
            }
        });
    }

    public function toData(): CreateRaftData
    {
        $validated = $this->validated();

        return new CreateRaftData(
            code: (string) $validated['code'],
            name: isset($validated['name']) ? (string) $validated['name'] : null,
            areaId: (int) $validated['area_id'],
            latitude: isset($validated['latitude']) ? (float) $validated['latitude'] : null,
            longitude: isset($validated['longitude']) ? (float) $validated['longitude'] : null,
            note: isset($validated['note']) ? (string) $validated['note'] : null,
        );
    }

    private function ownedFarmId(): ?int
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return null;
        }

        $farmId = Farm::query()
            ->where('owner_user_id', $user->id)
            ->value('id');

        return is_numeric($farmId) ? (int) $farmId : null;
    }

    private function hasCoordinateValue(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }
}
