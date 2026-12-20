<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Order\OrderTestSupport;
use Tests\TestCase;

class AdminStatsApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    public function test_admin_stats_returns_real_sql_aggregates_and_blocks_non_admin(): void
    {
        $seeded = $this->seedAcceptedAgreement();
        $this->makeUser(RoleCode::Customer, UserStatus::Locked);

        Sanctum::actingAs($seeded['trader']);
        $this->getJson('/api/v1/admin/stats')->assertForbidden();

        // Create 1 real order
        $this->postJson('/api/v1/orders', [
            'rfq_id' => $seeded['rfq']->id,
        ])->assertCreated();

        $admin = $this->makeUser(RoleCode::Admin);
        Sanctum::actingAs($admin);

        $res = $this->getJson('/api/v1/admin/stats');
        $res->assertOk()
            ->assertJsonPath('data.users.total', 4)
            ->assertJsonPath('data.users.locked', 1)
            ->assertJsonPath('data.users.by_role.FARMER', 1)
            ->assertJsonPath('data.users.by_role.TRADER', 1)
            ->assertJsonPath('data.users.by_role.CUSTOMER', 1)
            ->assertJsonPath('data.users.by_role.ADMIN', 1)
            ->assertJsonPath('data.farms.total', 1)
            ->assertJsonPath('data.supply_listings.total', 1)
            ->assertJsonPath('data.supply_listings.open', 1)
            ->assertJsonPath('data.rfqs.total', 1)
            ->assertJsonPath('data.rfqs.accepted', 1)
            ->assertJsonPath('data.orders.total', 1)
            ->assertJsonPath('data.orders.active', 1)
            ->assertJsonPath('data.orders.completed', 0)
            ->assertJsonPath('data.orders.cancelled', 0)
            ->assertJsonPath('data.orders.total_confirmed_payment_vnd', 0)
            ->assertJsonPath('data.purchase_requests.total', 0)
            ->assertJsonPath('data.purchase_requests.new', 0);
    }
}
