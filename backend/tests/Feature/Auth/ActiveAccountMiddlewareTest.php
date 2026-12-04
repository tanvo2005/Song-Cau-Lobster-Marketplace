<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ActiveAccountMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN_ENDPOINT = '/api/v1/auth/login';

    private const LOGOUT_ENDPOINT = '/api/v1/auth/logout';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    #[DataProvider('inactiveStatusProvider')]
    public function test_authenticated_token_is_blocked_after_account_becomes_inactive(
        UserStatus $status,
    ): void {
        $user = $this->createActiveUser();
        $token = $this->postJson(self::LOGIN_ENDPOINT, [
            'email' => 'active@example.com',
            'password' => 'Seafood123',
        ])->assertOk()->json('data.token');

        $user->status = $status;
        $user->save();

        $this->withToken($token)
            ->post(self::LOGOUT_ENDPOINT)
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'Tài khoản đã bị khóa hoặc chưa được kích hoạt.'
            );
    }

    public static function inactiveStatusProvider(): array
    {
        return [
            'locked account' => [UserStatus::Locked],
            'pending account' => [UserStatus::Pending],
        ];
    }

    private function createActiveUser(): User
    {
        $user = new User([
            'full_name' => 'Active User',
            'email' => 'active@example.com',
            'phone' => '0901234567',
            'password' => 'Seafood123',
        ]);
        $user->role_id = Role::query()->where('code', RoleCode::Farmer->value)->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }
}
