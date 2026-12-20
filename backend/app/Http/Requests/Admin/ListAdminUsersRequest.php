<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListAdminUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', 'string', Rule::in(array_map(static fn (RoleCode $r): string => $r->value, RoleCode::cases()))],
            'status' => ['nullable', 'string', Rule::in(array_map(static fn (UserStatus $s): string => $s->value, UserStatus::cases()))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{q: ?string, role: ?string, status: ?string, per_page: int}
     */
    public function filters(): array
    {
        $v = $this->validated();
        $q = isset($v['q']) ? trim((string) $v['q']) : '';

        return [
            'q' => $q === '' ? null : $q,
            'role' => isset($v['role']) ? (string) $v['role'] : null,
            'status' => isset($v['status']) ? (string) $v['status'] : null,
            'per_page' => isset($v['per_page']) ? (int) $v['per_page'] : 20,
        ];
    }
}
