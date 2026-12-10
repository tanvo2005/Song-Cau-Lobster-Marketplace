<?php

declare(strict_types=1);

namespace Tests\Feature\User\Concerns;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\TraderProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

trait ProfileTestSupport
{
    protected const PROFILE_ENDPOINT = '/api/v1/me';

    protected const LOGIN_ENDPOINT = '/api/v1/auth/login';

    protected function setUp(): void
    {
        parent::setUp();

        $roleFixtures = [];

        foreach (array_values(RoleCode::cases()) as $index => $roleCode) {
            $roleFixtures[] = [
                'id' => $index + 1,
                'code' => $roleCode->value,
                'name' => $roleCode->label(),
            ];
        }

        DB::table('roles')->insertOrIgnore($roleFixtures);
    }

    protected function createUser(
        RoleCode $roleCode,
        string $email = 'profile@example.com',
    ): User {
        $user = new User([
            'full_name' => 'Role Test User',
            'email' => $email,
            'phone' => '0901234567',
            'password' => 'Seafood123',
        ]);
        $user->role_id = Role::query()
            ->where('code', $roleCode->value)
            ->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }

    protected function createTraderProfile(User $user): TraderProfile
    {
        return TraderProfile::query()->create([
            'user_id' => $user->id,
            'business_name' => 'Original Business',
            'address' => 'Original Address',
            'note' => 'Original Note',
        ]);
    }

    protected function loginAs(User $user): string
    {
        return (string) $this->postJson(self::LOGIN_ENDPOINT, [
            'email' => $user->email,
            'password' => 'Seafood123',
        ])
            ->assertOk()
            ->json('data.token');
    }
}
