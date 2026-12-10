<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Data\Auth\CreateAdminData;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CreateAdminService
{
    public function create(CreateAdminData $data): User
    {
        return DB::transaction(function () use ($data): User {
            $adminRole = Role::query()
                ->where('code', RoleCode::Admin->value)
                ->first();

            if ($adminRole === null) {
                throw new RuntimeException(__('auth.admin_role_missing'));
            }

            $user = new User([
                'full_name' => $data->fullName,
                'email' => $data->email,
                'phone' => $data->phone,
                'password' => $data->password,
            ]);
            // BR02 / NFR04: role_id và status luôn do server gán tường minh.
            $user->role_id = $adminRole->id;
            $user->status = UserStatus::Active;
            $user->save();

            return $user->load('role');
        });
    }
}
