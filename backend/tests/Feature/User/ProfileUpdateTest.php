<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Enums\RoleCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\User\Concerns\ProfileTestSupport;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use ProfileTestSupport;
    use RefreshDatabase;

    public function test_patch_updates_name_and_normalizes_phone(): void
    {
        $user = $this->createUser(RoleCode::Farmer);
        $token = $this->loginAs($user);

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, [
                'full_name' => '  Updated Farmer  ',
                'phone' => ' +84 901-234.567 ',
            ])
            ->assertOk()
            ->assertJsonPath('data.user.full_name', 'Updated Farmer')
            ->assertJsonPath('data.user.phone', '+84901234567')
            ->assertJsonPath('message', 'Cập nhật hồ sơ thành công.')
            ->assertJsonPath('data.trader_profile', null);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'full_name' => 'Updated Farmer',
            'phone' => '+84901234567',
        ]);
    }

    public function test_patch_rejects_invalid_phone(): void
    {
        $user = $this->createUser(RoleCode::Farmer);
        $token = $this->loginAs($user);

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, ['phone' => '12345'])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['phone']]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => '0901234567',
        ]);
    }

    #[DataProvider('profileFieldLengthProvider')]
    public function test_patch_rejects_profile_fields_over_their_limits(
        RoleCode $roleCode,
        string $field,
        string $value,
    ): void {
        $user = $this->createUser($roleCode);
        $token = $this->loginAs($user);

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, [$field => $value])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => [$field]]);
    }

    public static function profileFieldLengthProvider(): array
    {
        return [
            'full name too short' => [RoleCode::Farmer, 'full_name', 'A'],
            'full name too long' => [RoleCode::Farmer, 'full_name', str_repeat('N', 121)],
            'business name too long' => [RoleCode::Trader, 'business_name', str_repeat('B', 161)],
            'address too long' => [RoleCode::Trader, 'address', str_repeat('A', 256)],
            'note too long' => [RoleCode::Trader, 'note', str_repeat('N', 501)],
        ];
    }

    public function test_patch_rejects_empty_body_and_requests_without_editable_fields(): void
    {
        $user = $this->createUser(RoleCode::Farmer);
        $token = $this->loginAs($user);

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, [])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.profile.0',
                'Vui lòng cung cấp ít nhất một thông tin hợp lệ để cập nhật.'
            );

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, [
                'email' => 'new@example.com',
                'role_id' => 1,
                'status' => 'locked',
            ])
            ->assertUnprocessable();
    }

    public function test_trader_can_update_and_clear_profile_fields(): void
    {
        $user = $this->createUser(RoleCode::Trader);
        $this->createTraderProfile($user);
        $token = $this->loginAs($user);

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, [
                'business_name' => 'Song Cau Seafood',
                'address' => 'Xuan Dai, Song Cau',
                'note' => '  ',
            ])
            ->assertOk()
            ->assertJsonPath('data.trader_profile.business_name', 'Song Cau Seafood')
            ->assertJsonPath('data.trader_profile.address', 'Xuan Dai, Song Cau')
            ->assertJsonPath('data.trader_profile.note', null);

        $this->assertDatabaseHas('trader_profiles', [
            'user_id' => $user->id,
            'business_name' => 'Song Cau Seafood',
            'address' => 'Xuan Dai, Song Cau',
            'note' => null,
        ]);
    }

    public function test_trader_patch_creates_missing_profile(): void
    {
        $user = $this->createUser(RoleCode::Trader);
        $token = $this->loginAs($user);

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, ['business_name' => 'New Trader'])
            ->assertOk()
            ->assertJsonPath('data.trader_profile.user_id', $user->id)
            ->assertJsonPath('data.trader_profile.business_name', 'New Trader');

        $this->assertDatabaseHas('trader_profiles', [
            'user_id' => $user->id,
            'business_name' => 'New Trader',
        ]);
    }

    #[DataProvider('nonTraderRoleProvider')]
    public function test_non_trader_cannot_update_trader_profile_fields(
        RoleCode $roleCode,
    ): void {
        $user = $this->createUser($roleCode);
        $token = $this->loginAs($user);

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, [
                'full_name' => 'Updated Name',
                'business_name' => 'Not Allowed',
                'address' => 'Not Allowed',
                'note' => 'Not Allowed',
            ])
            ->assertOk()
            ->assertJsonPath('data.user.full_name', 'Updated Name')
            ->assertJsonPath('data.trader_profile', null);

        $this->assertDatabaseMissing('trader_profiles', ['user_id' => $user->id]);

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, ['business_name' => 'Ignored'])
            ->assertUnprocessable();
    }

    public static function nonTraderRoleProvider(): array
    {
        return [
            'farmer' => [RoleCode::Farmer],
            'customer' => [RoleCode::Customer],
            'admin' => [RoleCode::Admin],
        ];
    }
}
