<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Order\OrderTestSupport;
use Tests\TestCase;

final class AdminUserApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        parent::tearDown();
    }

    public function test_non_admin_blocked_and_admin_can_search_filter_and_view_user_without_n_plus_1(): void
    {
        $admin = $this->makeUser(RoleCode::Admin);
        $trader = $this->makeUser(RoleCode::Trader);
        $trader->full_name = 'Nguyễn Thương Lái Đặc Biệt';
        $trader->save();
        $farmer = $this->makeUser(RoleCode::Farmer);

        Sanctum::actingAs($trader);
        $this->getJson('/api/v1/admin/users')->assertForbidden();

        Model::preventLazyLoading(true);
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/users?q=Đặc Biệt&role=TRADER&status=active')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $trader->id)
            ->assertJsonMissingPath('data.0.password');

        $this->getJson('/api/v1/admin/users/'.$farmer->id)
            ->assertOk()
            ->assertJsonPath('data.id', $farmer->id)
            ->assertJsonPath('data.role.code', 'FARMER');

        $this->getJson('/api/v1/admin/users/abc')->assertNotFound();
    }

    public function test_admin_lock_revokes_all_sanctum_tokens_prevents_self_lock_and_unlock_restores_active(): void
    {
        $admin = $this->makeUser(RoleCode::Admin);
        $target = $this->makeUser(RoleCode::Trader);
        $plainToken = $target->createToken('mobile-session')->plainTextToken;
        $this->assertSame(1, $target->tokens()->count());

        Sanctum::actingAs($admin);

        // Self-lock blocked 409
        $this->postJson('/api/v1/admin/users/'.$admin->id.'/lock', [
            'reason' => 'Thử tự khóa chính mình',
        ])->assertStatus(409);

        // Short reason 422
        $this->postJson('/api/v1/admin/users/'.$target->id.'/lock', [
            'reason' => 'abc',
        ])->assertStatus(422);

        // Lock target -> revokes tokens + audit
        $this->postJson('/api/v1/admin/users/'.$target->id.'/lock', [
            'reason' => 'Vi phạm quy định giao dịch trên nền tảng',
        ])->assertOk()
            ->assertJsonPath('data.status', 'locked')
            ->assertJsonPath('data.locked_reason', 'Vi phạm quy định giao dịch trên nền tảng');

        $this->assertSame(0, $target->tokens()->count());
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'user.lock',
            'entity_type' => 'user',
            'entity_id' => $target->id,
        ]);

        // Old Bearer token is rejected 401
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$plainToken)
            ->getJson('/api/v1/me')
            ->assertUnauthorized();

        // Re-act as admin and unlock
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/users/'.$target->id.'/unlock')
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.locked_reason', null);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'user.unlock',
            'entity_type' => 'user',
            'entity_id' => $target->id,
        ]);

        // Unlocking already active user -> 409
        $this->postJson('/api/v1/admin/users/'.$target->id.'/unlock')->assertStatus(409);
        $this->assertSame(UserStatus::Active, User::findOrFail($target->id)->status);
    }
}
