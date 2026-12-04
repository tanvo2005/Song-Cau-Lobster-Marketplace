<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\User\Concerns\ProfileTestSupport;
use Tests\TestCase;

class ProfileViewTest extends TestCase
{
    use ProfileTestSupport;
    use RefreshDatabase;

    #[DataProvider('roleProvider')]
    public function test_get_returns_only_the_authenticated_users_profile(
        RoleCode $roleCode,
    ): void {
        $user = $this->createUser($roleCode);
        $profile = $roleCode === RoleCode::Trader
            ? $this->createTraderProfile($user)
            : null;
        $token = $this->loginAs($user);

        Auth::forgetGuards();
        $response = $this->withToken($token)
            ->get(self::PROFILE_ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        if ($profile === null) {
            $response->assertJsonPath('data.trader_profile', null);

            return;
        }

        $response
            ->assertJsonPath('data.trader_profile.user_id', $user->id)
            ->assertJsonPath('data.trader_profile.business_name', $profile->business_name)
            ->assertJsonPath('data.trader_profile.address', $profile->address)
            ->assertJsonPath('data.trader_profile.note', $profile->note)
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'full_name', 'email', 'phone', 'status', 'role', 'created_at'],
                    'trader_profile' => [
                        'user_id',
                        'business_name',
                        'address',
                        'note',
                        'created_at',
                        'updated_at',
                    ],
                ],
            ]);
    }

    public static function roleProvider(): array
    {
        return array_map(
            static fn (RoleCode $roleCode): array => [$roleCode],
            RoleCode::cases(),
        );
    }

    public function test_get_returns_null_profile_for_trader_without_a_profile_row(): void
    {
        $user = $this->createUser(RoleCode::Trader);
        $token = $this->loginAs($user);

        Auth::forgetGuards();
        $this->withToken($token)
            ->get(self::PROFILE_ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.trader_profile', null);
    }

    public function test_get_without_token_returns_json_unauthorized(): void
    {
        $this->get(self::PROFILE_ENDPOINT)
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', 'Bạn chưa đăng nhập.');
    }

    public function test_locked_account_cannot_view_profile(): void
    {
        $user = $this->createUser(RoleCode::Farmer);
        $token = $this->loginAs($user);
        $user->status = UserStatus::Locked;
        $user->save();

        Auth::forgetGuards();
        $this->withToken($token)
            ->get(self::PROFILE_ENDPOINT)
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'Tài khoản đã bị khóa hoặc chưa được kích hoạt.'
            );
    }
}
