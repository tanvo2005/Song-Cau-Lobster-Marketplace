<?php

declare(strict_types=1);

namespace App\Http\Requests\Raft;

use App\Data\Raft\UpdateRaftData;
use App\Models\Raft;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateRaftRequest extends FormRequest
{
    private const MIN_CODE_LENGTH = 1;

    private const MAX_CODE_LENGTH = 30;

    private const CODE_PATTERN = '/^[A-Z0-9\/_-]+$/';

    private const MAX_NAME_LENGTH = 120;

    private const MAX_NOTE_LENGTH = 500;

    private const EDITABLE_FIELDS = [
        'code',
        'name',
        'area_id',
        'latitude',
        'longitude',
        'note',
    ];

    public function authorize(): bool
    {
        $user = $this->user();
        $raft = $this->route('raft');

        if (! $user instanceof User || ! $raft instanceof Raft) {
            return false;
        }

        $raft->loadMissing('farm');

        return Gate::forUser($user)->allows('update', $raft);
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        if ($this->exists('code') && is_string($this->input('code'))) {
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
        $raft = $this->route('raft');
        $codeRules = [
            'sometimes',
            'required',
            'string',
            'min:'.self::MIN_CODE_LENGTH,
            'max:'.self::MAX_CODE_LENGTH,
            'regex:'.self::CODE_PATTERN,
        ];

        if ($raft instanceof Raft) {
            $codeRules[] = Rule::unique('rafts', 'code')
                ->where('farm_id', $raft->farm_id)
                ->ignore($raft->id);
        }

        return [
            'code' => $codeRules,
            'name' => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_NAME_LENGTH],
            'area_id' => ['sometimes', 'required', 'integer', Rule::exists('areas', 'id')->where('is_active', true)],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'note' => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasEditableInput()) {
                $validator->errors()->add('raft', __('raft.update_empty'));

                return;
            }

            if ($validator->errors()->has('latitude') || $validator->errors()->has('longitude')) {
                return;
            }

            $raft = $this->route('raft');
            if (! $raft instanceof Raft) {
                return;
            }

            $resultingLat = $this->exists('latitude') ? $this->input('latitude') : $raft->latitude;
            $resultingLng = $this->exists('longitude') ? $this->input('longitude') : $raft->longitude;

            $hasLat = $resultingLat !== null && $resultingLat !== '';
            $hasLng = $resultingLng !== null && $resultingLng !== '';

            if ($hasLat && ! $hasLng) {
                $validator->errors()->add('longitude', __('raft.coordinate_pair_required'));
            } elseif (! $hasLat && $hasLng) {
                $validator->errors()->add('latitude', __('raft.coordinate_pair_required'));
            }
        });
    }

    public function toData(): UpdateRaftData
    {
        $validated = $this->validated();
        $fields = array_intersect_key($validated, array_flip(self::EDITABLE_FIELDS));

        if (isset($fields['area_id'])) {
            $fields['area_id'] = (int) $fields['area_id'];
        }

        if (array_key_exists('latitude', $fields)) {
            $fields['latitude'] = $fields['latitude'] === null ? null : (float) $fields['latitude'];
        }

        if (array_key_exists('longitude', $fields)) {
            $fields['longitude'] = $fields['longitude'] === null ? null : (float) $fields['longitude'];
        }

        return new UpdateRaftData($fields);
    }

    private function hasEditableInput(): bool
    {
        return array_intersect(array_keys($this->all()), self::EDITABLE_FIELDS) !== [];
    }
}
