<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\TraderProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Feature\User\Concerns\ProfileTestSupport;
use Tests\TestCase;

class ProfileSecurityTest extends TestCase
{
    use ProfileTestSupport;
    use RefreshDatabase;

    public function test_patch_ignores_identity_and_security_fields(): void
    {
        $user = $this->createUser(RoleCode::Farmer);
        $originalPassword = $user->password;
        $token = $this->loginAs($user);

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, [
                'full_name' => 'Safe Name',
                'email' => 'attacker@example.com',
                'role' => RoleCode::Admin->value,
                'role_id' => 4,
                'status' => UserStatus::Locked->value,
                'password' => 'NewPassword123',
                'id' => $user->id + 1,
                'user_id' => $user->id + 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.user.full_name', 'Safe Name')
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.user.role.code', RoleCode::Farmer->value)
            ->assertJsonPath('data.user.status', UserStatus::Active->value);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => $user->email,
            'role_id' => $user->role_id,
            'status' => UserStatus::Active->value,
            'password' => $originalPassword,
        ]);
        $this->assertDatabaseMissing('users', ['email' => 'attacker@example.com']);
    }

    public function test_patch_cannot_modify_another_users_profile(): void
    {
        $owner = $this->createUser(RoleCode::Farmer);
        $otherUser = $this->createUser(RoleCode::Customer, 'other@example.com');
        $token = $this->loginAs($owner);

        Auth::forgetGuards();
        $this->withToken($token)
            ->patchJson(self::PROFILE_ENDPOINT, [
                'full_name' => 'Owner Updated',
                'id' => $otherUser->id,
                'user_id' => $otherUser->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.user.id', $owner->id);

        $this->assertDatabaseHas('users', [
            'id' => $owner->id,
            'full_name' => 'Owner Updated',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $otherUser->id,
            'full_name' => $otherUser->full_name,
        ]);
    }

    public function test_profile_update_rolls_back_user_changes_when_trader_profile_save_fails(): void
    {
        $user = $this->createUser(RoleCode::Trader);
        $this->createTraderProfile($user);
        $token = $this->loginAs($user);

        Event::listen(
            'eloquent.saving: '.TraderProfile::class,
            static function (): never {
                throw new RuntimeException('Simulated trader profile persistence failure.');
            }
        );

        $this->withoutExceptionHandling();

        try {
            Auth::forgetGuards();
            $this->withToken($token)->patchJson(self::PROFILE_ENDPOINT, [
                'full_name' => 'Must Roll Back',
                'business_name' => 'Must Not Persist',
            ]);
            self::fail('Expected trader profile persistence to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Simulated trader profile persistence failure.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'full_name' => 'Role Test User',
        ]);
        $this->assertDatabaseHas('trader_profiles', [
            'user_id' => $user->id,
            'business_name' => 'Original Business',
        ]);
    }

    public function test_patch_without_token_returns_json_unauthorized(): void
    {
        $this->patch(self::PROFILE_ENDPOINT, ['full_name' => 'No Token'])
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', 'Bạn chưa đăng nhập.');
    }
}
