<?php

declare(strict_types=1);

namespace Tests\Feature\Stats;

use App\Enums\FarmVerificationStatus;
use App\Enums\RaftStatus;
use App\Enums\RoleCode;
use App\Enums\SupplyListingStatus;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Farm;
use App\Models\LobsterSpecies;
use App\Models\Raft;
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class PublicStatsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_public_stats_returns_exact_three_aggregate_metrics_excluding_inactive_and_deleted_records(): void
    {
        $area = Area::query()->firstOrCreate(
            ['code' => 'SC-XD'],
            ['name' => 'Phường Xuân Đài', 'level' => 'ward', 'is_active' => true, 'sort_order' => 1]
        );
        $species = LobsterSpecies::query()->firstOrCreate(
            ['code' => 'BONG'],
            ['name' => 'Tôm hùm bông', 'is_active' => true, 'sort_order' => 1]
        );
        $sizeGrade = SizeGrade::query()->firstOrCreate(
            ['code' => 'L1'],
            ['name' => 'Loại 1', 'min_weight_g' => 500, 'max_weight_g' => 999, 'is_active' => true, 'sort_order' => 1]
        );

        // 1. Valid active farmer #1 + farm #1 + 2 active rafts + 1 inactive raft + 1 deleted raft + 2 open listings + 1 draft + 1 sold_out
        $farmer1 = $this->createFarmer('farmer1@example.test', UserStatus::Active);
        $farm1 = $this->createFarm($farmer1, $area, 'Hộ nuôi Active 1', FarmVerificationStatus::Verified);
        $this->createRaft($farm1, $area, 'B01', RaftStatus::Active);
        $this->createRaft($farm1, $area, 'B02', RaftStatus::Active);
        $this->createRaft($farm1, $area, 'B03', RaftStatus::Inactive);
        $deletedRaft = $this->createRaft($farm1, $area, 'B04', RaftStatus::Active);
        $deletedRaft->delete();

        $this->createListing($farm1, $area, $species, $sizeGrade, SupplyListingStatus::Open, '52.000');
        $this->createListing($farm1, $area, $species, $sizeGrade, SupplyListingStatus::Open, '1200.500');
        $this->createListing($farm1, $area, $species, $sizeGrade, SupplyListingStatus::Draft, '999.000');
        $this->createListing($farm1, $area, $species, $sizeGrade, SupplyListingStatus::SoldOut, '0.000');
        $deletedListing = $this->createListing($farm1, $area, $species, $sizeGrade, SupplyListingStatus::Open, '500.000');
        $deletedListing->delete();

        // 2. Valid active farmer #2 + unverified farm #2 + 1 active raft + 1 open listing (0.250 kg)
        $farmer2 = $this->createFarmer('farmer2@example.test', UserStatus::Active);
        $farm2 = $this->createFarm($farmer2, $area, 'Hộ nuôi Active 2', FarmVerificationStatus::Unsubmitted);
        $this->createRaft($farm2, $area, 'B05', RaftStatus::Active);
        $this->createListing($farm2, $area, $species, $sizeGrade, SupplyListingStatus::Open, '0.250');

        // 3. Soft-deleted farm (must NOT count farm, its active raft, or its open listing)
        $farmer3 = $this->createFarmer('farmer3@example.test', UserStatus::Active);
        $farmDeleted = $this->createFarm($farmer3, $area, 'Hộ nuôi Đã Xóa', FarmVerificationStatus::Verified);
        $this->createRaft($farmDeleted, $area, 'B06', RaftStatus::Active);
        $this->createListing($farmDeleted, $area, $species, $sizeGrade, SupplyListingStatus::Open, '300.000');
        $farmDeleted->delete();

        // 4. Locked farmer (must NOT count farm, its active raft, or its open listing)
        $farmerLocked = $this->createFarmer('farmer.locked@example.test', UserStatus::Locked);
        $farmLocked = $this->createFarm($farmerLocked, $area, 'Hộ nuôi Chủ Khóa', FarmVerificationStatus::Verified);
        $this->createRaft($farmLocked, $area, 'B07', RaftStatus::Active);
        $this->createListing($farmLocked, $area, $species, $sizeGrade, SupplyListingStatus::Open, '400.000');

        // 5. Pending farmer (must NOT count)
        $farmerPending = $this->createFarmer('farmer.pending@example.test', UserStatus::Pending);
        $farmPending = $this->createFarm($farmerPending, $area, 'Hộ nuôi Chủ Pending', FarmVerificationStatus::Unsubmitted);
        $this->createRaft($farmPending, $area, 'B08', RaftStatus::Active);
        $this->createListing($farmPending, $area, $species, $sizeGrade, SupplyListingStatus::Open, '100.000');

        // 6. Soft-deleted active farmer (must NOT count)
        $farmerSoftDel = $this->createFarmer('farmer.del@example.test', UserStatus::Active);
        $farmOwnerDel = $this->createFarm($farmerSoftDel, $area, 'Hộ nuôi Chủ Đã Xóa', FarmVerificationStatus::Verified);
        $this->createRaft($farmOwnerDel, $area, 'B09', RaftStatus::Active);
        $this->createListing($farmOwnerDel, $area, $species, $sizeGrade, SupplyListingStatus::Open, '200.000');
        $farmerSoftDel->delete();

        // Guest call (no auth token required)
        $response = $this->getJson('/api/v1/public/stats');

        $response->assertOk();

        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertSame(
            ['farms_count', 'rafts_count', 'open_supply_quantity_kg'],
            array_keys($data),
            'Response must expose ONLY the 3 approved aggregate fields without verified_farms_count or any PII/IDs.'
        );
        $this->assertSame(2, $data['farms_count']);
        $this->assertSame(3, $data['rafts_count']);
        $this->assertSame('1252.750', $data['open_supply_quantity_kg']);
    }

    public function test_public_stats_returns_zeros_on_empty_database(): void
    {
        $response = $this->getJson('/api/v1/public/stats');

        $response->assertOk()
            ->assertExactJson([
                'data' => [
                    'farms_count' => 0,
                    'rafts_count' => 0,
                    'open_supply_quantity_kg' => '0.000',
                ],
            ]);
    }

    public function test_public_stats_uses_cache_within_ttl_and_refreshes_after_cache_clear(): void
    {
        $area = Area::query()->firstOrCreate(
            ['code' => 'SC-XD'],
            ['name' => 'Phường Xuân Đài', 'level' => 'ward', 'is_active' => true, 'sort_order' => 1]
        );

        $this->getJson('/api/v1/public/stats')
            ->assertOk()
            ->assertJsonPath('data.farms_count', 0);

        // Insert a new active farm after cache populated -> cached response should still return 0
        $farmer = $this->createFarmer('cached.farmer@example.test', UserStatus::Active);
        $this->createFarm($farmer, $area, 'Hộ nuôi Sau Cache', FarmVerificationStatus::Unsubmitted);

        $this->getJson('/api/v1/public/stats')
            ->assertOk()
            ->assertJsonPath('data.farms_count', 0);

        // After cache flush, fresh aggregate reflects 1
        Cache::flush();

        $this->getJson('/api/v1/public/stats')
            ->assertOk()
            ->assertJsonPath('data.farms_count', 1);
    }

    public function test_public_stats_only_allows_get_and_enforces_rate_limit_429(): void
    {
        $this->postJson('/api/v1/public/stats')->assertStatus(405);

        $maxAttempts = (int) config('public_stats.rate_limit_max_attempts', 120);
        $this->assertSame(120, $maxAttempts);

        // Exceed limit using isolated IP
        for ($i = 0; $i < $maxAttempts; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])
                ->getJson('/api/v1/public/stats')
                ->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])
            ->getJson('/api/v1/public/stats')
            ->assertStatus(429)
            ->assertJsonStructure(['message']);
    }

    public function test_public_stats_executes_bounded_aggregate_queries_without_n_plus_one(): void
    {
        $queryCount = 0;
        DB::listen(static function () use (&$queryCount): void {
            $queryCount++;
        });

        $this->getJson('/api/v1/public/stats')->assertOk();

        // At most 3 aggregate queries (+ optional cache table queries if database cache driver)
        $this->assertLessThanOrEqual(6, $queryCount);
    }

    private function createFarmer(string $email, UserStatus $status): User
    {
        $role = Role::query()->where('code', RoleCode::Farmer->value)->firstOrFail();
        $user = new User([
            'full_name' => 'Hộ nuôi '.$email,
            'email' => $email,
            'phone' => '09'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'password' => Hash::make('Secret@123'),
        ]);
        $user->role_id = $role->id;
        $user->status = $status;
        $user->save();

        return $user;
    }

    private function createFarm(User $owner, Area $area, string $name, FarmVerificationStatus $verif): Farm
    {
        $farm = new Farm([
            'name' => $name,
            'representative_name' => $owner->full_name,
            'phone' => $owner->phone,
            'area_id' => $area->id,
            'address' => 'Sông Cầu, Phú Yên',
        ]);
        $farm->owner_user_id = $owner->id;
        $farm->verification_status = $verif;
        $farm->save();

        return $farm;
    }

    private function createRaft(Farm $farm, Area $area, string $code, RaftStatus $status): Raft
    {
        $raft = new Raft([
            'code' => $code,
            'name' => 'Bè '.$code,
            'area_id' => $area->id,
        ]);
        $raft->farm_id = $farm->id;
        $raft->status = $status;
        $raft->save();

        return $raft;
    }

    private function createListing(
        Farm $farm,
        Area $area,
        LobsterSpecies $species,
        SizeGrade $sizeGrade,
        SupplyListingStatus $status,
        string $availableKg,
    ): SupplyListing {
        $listing = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm '.$farm->name,
            'expected_quantity_kg' => '2000.000',
            'available_quantity_kg' => $availableKg,
            'reference_price' => 1200000,
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = $status;
        $listing->save();

        return $listing;
    }
}
