<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\RoleCode;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN_ENDPOINT = '/api/v1/auth/login';

    private const LOGOUT_ENDPOINT = '/api/v1/auth/logout';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_logout_revokes_only_the_current_token_and_cannot_reuse_it(): void
    {
        $user = $this->createUser();
        $firstToken = $this->loginAndGetToken();
        $secondToken = $this->loginAndGetToken();

        Auth::forgetGuards();
        $this->withToken($firstToken)
            ->postJson(self::LOGOUT_ENDPOINT)
            ->assertOk()
            ->assertExactJson(['message' => 'Đăng xuất thành công.']);

        $this->assertSame(1, $user->tokens()->count());

        Auth::forgetGuards();
        $this->withToken($firstToken)
            ->post(self::LOGOUT_ENDPOINT)
            ->assertUnauthorized()
            ->assertJsonStructure(['message']);

        Auth::forgetGuards();
        $this->withToken($secondToken)
            ->postJson(self::LOGOUT_ENDPOINT)
            ->assertOk();
    }

    public function test_logout_without_a_token_returns_json_unauthorized_without_accept_header(): void
    {
        $this->post(self::LOGOUT_ENDPOINT)
            ->assertUnauthorized()
            ->assertJsonStructure(['message']);
    }

    private function createUser(): User
    {
        $user = new User([
            'full_name' => 'Logout User',
            'email' => 'logout@example.com',
            'phone' => '0901234567',
            'password' => 'Seafood123',
        ]);
        $user->role_id = Role::query()->where('code', RoleCode::Farmer->value)->value('id');
        $user->save();

        return $user;
    }

    private function loginAndGetToken(): string
    {
        return (string) $this->postJson(self::LOGIN_ENDPOINT, [
            'email' => 'logout@example.com',
            'password' => 'Seafood123',
        ])
            ->assertOk()
            ->json('data.token');
    }
}
