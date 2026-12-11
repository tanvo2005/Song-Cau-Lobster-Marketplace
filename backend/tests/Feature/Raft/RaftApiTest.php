<?php

declare(strict_types=1);

namespace Tests\Feature\Raft;

use App\Enums\FarmVerificationStatus;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Http\Resources\Raft\RaftOwnerResource;
use App\Http\Resources\Raft\RaftPublicSummaryResource;
use App\Models\Area;
use App\Models\Farm;
use App\Models\Raft;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RaftApiTest extends TestCase
{
    use RefreshDatabase;

    private const RAFTS_ENDPOINT = '/api/v1/farmer/rafts';

    public function test_farmer_without_farm_receives_409_on_list_and_create(): void
    {
        $this->seed(CatalogSeeder::class);

        $farmer = $this->createUser(RoleCode::Farmer, 'no-farm-raft@example.test');
        $token = $this->issueToken($farmer);
        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');

        $this->withToken($token)
            ->getJson(self::RAFTS_ENDPOINT)
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->withToken($token)
            ->postJson(self::RAFTS_ENDPOINT, [
                'code' => 'BE-01',
                'area_id' => $areaId,
            ])
            ->assertConflict()
            ->assertJsonStructure(['message']);
    }

    /**
     * AC04, FR08, FR09, BR24, NFR15: Tạo bè có tọa độ, chuẩn hóa mã bè IN HOA, trả JSON number và khóa trường nội bộ.
     */
    public function test_farmer_can_create_raft_with_coordinates_normalizes_code_and_ignores_locked_fields(): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer, $farm] = $this->createFarmerWithFarm('create-raft@example.test', $areaId);
        [, $otherFarm] = $this->createFarmerWithFarm('other-farm@example.test', $areaId);
        $token = $this->issueToken($farmer);

        $response = $this->withToken($token)->postJson(self::RAFTS_ENDPOINT, [
            'code' => '  be-01/a_1  ',
            'name' => '  Bè lồng khu A  ',
            'area_id' => $areaId,
            'latitude' => 13.4512345,
            'longitude' => 109.2234567,
            'note' => '  Bè nuôi tôm hùm xanh  ',
            'farm_id' => $otherFarm->id,
            'status' => 'inactive',
            'location_visibility' => 'exact',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'farm_id',
                    'code',
                    'name',
                    'area_id',
                    'area' => ['id', 'code', 'name', 'level'],
                    'latitude',
                    'longitude',
                    'location_visibility',
                    'status',
                    'note',
                    'created_at',
                    'updated_at',
                ],
                'message',
            ])
            ->assertJsonPath('data.farm_id', $farm->id)
            ->assertJsonPath('data.code', 'BE-01/A_1')
            ->assertJsonPath('data.name', 'Bè lồng khu A')
            ->assertJsonPath('data.area_id', $areaId)
            ->assertJsonPath('data.area.code', 'PHUONG_XUAN_DAI')
            ->assertJsonPath('data.area.name', 'Phường Xuân Đài')
            ->assertJsonPath('data.area.level', 'ward')
            ->assertJsonPath('data.location_visibility', 'area_only')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.note', 'Bè nuôi tôm hùm xanh')
            ->assertJsonMissingPath('data.deleted_at');

        $data = $response->json('data');
        $this->assertTrue(is_float($data['latitude']) || is_int($data['latitude']));
        $this->assertTrue(is_float($data['longitude']) || is_int($data['longitude']));
        $this->assertEqualsWithDelta(13.4512345, (float) $data['latitude'], 0.0000001);
        $this->assertEqualsWithDelta(109.2234567, (float) $data['longitude'], 0.0000001);

        $stored = DB::table('rafts')->where('id', $data['id'])->first();
        $this->assertNotNull($stored);
        $this->assertSame($farm->id, (int) $stored->farm_id);
        $this->assertSame('13.4512345', (string) $stored->latitude);
        $this->assertSame('109.2234567', (string) $stored->longitude);
        $this->assertSame('area_only', $stored->location_visibility);
        $this->assertSame('active', $stored->status);
    }

    public function test_farmer_can_create_raft_without_coordinates_and_normalizes_blank_optional_fields(): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_SONG_CAU');
        [$farmer] = $this->createFarmerWithFarm('no-coords@example.test', $areaId);
        $token = $this->issueToken($farmer);

        $response = $this->withToken($token)->postJson(self::RAFTS_ENDPOINT, [
            'code' => 'b01',
            'name' => '   ',
            'area_id' => $areaId,
            'latitude' => null,
            'longitude' => null,
            'note' => '   ',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.code', 'B01')
            ->assertJsonPath('data.name', null)
            ->assertJsonPath('data.note', null)
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null)
            ->assertJsonPath('data.location_visibility', 'area_only')
            ->assertJsonPath('data.status', 'active');
    }

    public function test_same_raft_code_is_allowed_across_farms_but_rejected_within_same_farm(): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmerA, $farmA] = $this->createFarmerWithFarm('dup-code-a@example.test', $areaId);
        [$farmerB] = $this->createFarmerWithFarm('dup-code-b@example.test', $areaId);

        $tokenA = $this->issueToken($farmerA);
        $tokenB = $this->issueToken($farmerB);

        $this->withToken($tokenA)
            ->postJson(self::RAFTS_ENDPOINT, ['code' => 'be-01', 'area_id' => $areaId])
            ->assertCreated();

        Auth::forgetGuards();
        $this->withToken($tokenB)
            ->postJson(self::RAFTS_ENDPOINT, ['code' => 'BE-01', 'area_id' => $areaId])
            ->assertCreated();

        Auth::forgetGuards();
        $this->withToken($tokenA)
            ->post(self::RAFTS_ENDPOINT, ['code' => '  be-01  ', 'area_id' => $areaId])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['code']]);

        $this->assertSame(1, DB::table('rafts')->where('farm_id', $farmA->id)->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidStorePayloadProvider')]
    public function test_store_rejects_invalid_payloads_with_json_422_without_accept_header(
        array $overrides,
        string $errorField,
    ): void {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer] = $this->createFarmerWithFarm('invalid-raft-store@example.test', $areaId);
        $token = $this->issueToken($farmer);

        $payload = array_merge([
            'code' => 'BE-01',
            'name' => 'Bè hợp lệ',
            'area_id' => $areaId,
            'latitude' => null,
            'longitude' => null,
            'note' => null,
        ], $overrides);

        $this->withToken($token)
            ->post(self::RAFTS_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$errorField]]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidStorePayloadProvider(): array
    {
        return [
            'empty code' => [['code' => ''], 'code'],
            'whitespace code' => [['code' => '   '], 'code'],
            'code too long' => [['code' => str_repeat('A', 31)], 'code'],
            'code with vietnamese accent' => [['code' => 'Bè 01'], 'code'],
            'code with space' => [['code' => 'BE 01'], 'code'],
            'code with invalid symbol' => [['code' => 'Bè@01'], 'code'],
            'name too long' => [['name' => str_repeat('a', 121)], 'name'],
            'note too long' => [['note' => str_repeat('n', 501)], 'note'],
            'non-existent area_id' => [['area_id' => 999999], 'area_id'],
            'latitude without longitude' => [['latitude' => 13.45, 'longitude' => null], 'longitude'],
            'longitude without latitude' => [['latitude' => null, 'longitude' => 109.22], 'latitude'],
            'latitude below min' => [['latitude' => -90.0001, 'longitude' => 109.22], 'latitude'],
            'latitude above max' => [['latitude' => 90.0001, 'longitude' => 109.22], 'latitude'],
            'longitude below min' => [['latitude' => 13.45, 'longitude' => -180.0001], 'longitude'],
            'longitude above max' => [['latitude' => 13.45, 'longitude' => 180.0001], 'longitude'],
        ];
    }

    public function test_store_and_patch_reject_inactive_area_with_422(): void
    {
        $this->seed(CatalogSeeder::class);

        $activeAreaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer, $farm] = $this->createFarmerWithFarm('inactive-raft-area@example.test', $activeAreaId);
        $token = $this->issueToken($farmer);

        $inactiveAreaId = DB::table('areas')->insertGetId([
            'code' => 'INACTIVE_RAFT_AREA',
            'name' => 'Khu vực ngừng hoạt động',
            'level' => 'ward',
            'parent_id' => null,
            'latitude' => null,
            'longitude' => null,
            'sort_order' => 99,
            'is_active' => 0,
        ]);

        $this->withToken($token)
            ->post(self::RAFTS_ENDPOINT, [
                'code' => 'BE-01',
                'area_id' => $inactiveAreaId,
            ])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['area_id']]);

        $raftId = $this->insertRaft($farm->id, $activeAreaId, ['code' => 'BE-01']);

        $this->withToken($token)
            ->patch(self::RAFTS_ENDPOINT.'/'.$raftId, [
                'area_id' => $inactiveAreaId,
            ])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['area_id']]);
    }

    public function test_list_rafts_returns_only_own_rafts_ordered_by_code_asc_then_id_asc_with_filters_and_pagination(): void
    {
        $this->seed(CatalogSeeder::class);

        $area1 = $this->areaIdByCode('PHUONG_XUAN_DAI');
        $area2 = $this->areaIdByCode('PHUONG_SONG_CAU');
        [$farmerA, $farmA] = $this->createFarmerWithFarm('list-a@example.test', $area1);
        [, $farmB] = $this->createFarmerWithFarm('list-b@example.test', $area1);
        $tokenA = $this->issueToken($farmerA);

        // Chèn không theo thứ tự mã để chứng minh sắp xếp theo code ASC, id ASC (không phải id DESC)
        $this->insertRaft($farmA->id, $area1, ['code' => 'BE-03', 'status' => 'active']);
        $this->insertRaft($farmA->id, $area1, ['code' => 'BE-01', 'status' => 'inactive']);
        $this->insertRaft($farmA->id, $area2, ['code' => 'BE-02', 'status' => 'active']);
        $this->insertRaft($farmB->id, $area1, ['code' => 'BE-00', 'status' => 'active']);

        $all = $this->withToken($tokenA)
            ->getJson(self::RAFTS_ENDPOINT)
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonMissingPath('data.0.deleted_at');

        $this->assertSame(['BE-01', 'BE-02', 'BE-03'], array_column($all->json('data'), 'code'));

        $activeOnly = $this->withToken($tokenA)
            ->getJson(self::RAFTS_ENDPOINT.'?status=active')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
        $this->assertSame(['BE-02', 'BE-03'], array_column($activeOnly->json('data'), 'code'));

        $area1Only = $this->withToken($tokenA)
            ->getJson(self::RAFTS_ENDPOINT.'?area_id='.$area1)
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
        $this->assertSame(['BE-01', 'BE-03'], array_column($area1Only->json('data'), 'code'));

        $pageTwo = $this->withToken($tokenA)
            ->getJson(self::RAFTS_ENDPOINT.'?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3);
        $this->assertSame(['BE-03'], array_column($pageTwo->json('data'), 'code'));
    }

    #[DataProvider('invalidListQueryProvider')]
    public function test_list_rafts_rejects_invalid_query_parameters_with_422_without_accept_header(
        string $query,
        string $errorField,
    ): void {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer] = $this->createFarmerWithFarm('list-invalid@example.test', $areaId);
        $token = $this->issueToken($farmer);

        $this->withToken($token)
            ->get(self::RAFTS_ENDPOINT.'?'.$query)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$errorField]]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidListQueryProvider(): array
    {
        return [
            'invalid status' => ['status=deleted', 'status'],
            'non-positive area_id' => ['area_id=0', 'area_id'],
            'per_page below min' => ['per_page=0', 'per_page'],
            'per_page above max' => ['per_page=101', 'per_page'],
            'page below min' => ['page=0', 'page'],
        ];
    }

    public function test_list_rafts_avoids_n_plus_one_queries_for_area(): void
    {
        $this->seed(CatalogSeeder::class);

        $area1 = $this->areaIdByCode('PHUONG_XUAN_DAI');
        $area2 = $this->areaIdByCode('PHUONG_SONG_CAU');
        [$farmer, $farm] = $this->createFarmerWithFarm('nplus1-raft@example.test', $area1);
        $token = $this->issueToken($farmer);

        for ($i = 1; $i <= 5; $i++) {
            $this->insertRaft($farm->id, $i % 2 === 0 ? $area2 : $area1, [
                'code' => sprintf('BE-%02d', $i),
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->withToken($token)
            ->getJson(self::RAFTS_ENDPOINT)
            ->assertOk()
            ->assertJsonCount(5, 'data');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $areaQueries = array_filter(
            $queries,
            static fn (array $entry): bool => str_contains(strtolower($entry['query']), 'from `areas`')
        );

        $this->assertCount(1, $areaQueries);
        $this->assertNotNull($response->json('data.0.area.code'));
        $this->assertNotNull($response->json('data.4.area.code'));
    }

    public function test_farmer_can_view_own_raft_detail_and_non_existent_raft_returns_clean_404_json(): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer, $farm] = $this->createFarmerWithFarm('show-raft@example.test', $areaId);
        $token = $this->issueToken($farmer);

        $raftId = $this->insertRaft($farm->id, $areaId, [
            'code' => 'BE-09',
            'name' => 'Bè chi tiết',
            'latitude' => 13.4500000,
            'longitude' => 109.2200000,
        ]);

        $response = $this->withToken($token)
            ->getJson(self::RAFTS_ENDPOINT.'/'.$raftId)
            ->assertOk()
            ->assertJsonPath('data.id', $raftId)
            ->assertJsonPath('data.code', 'BE-09')
            ->assertJsonPath('data.area.code', 'PHUONG_XUAN_DAI')
            ->assertJsonPath('data.location_visibility', 'area_only')
            ->assertJsonMissingPath('data.deleted_at');

        $this->assertEqualsWithDelta(13.45, (float) $response->json('data.latitude'), 0.0000001);
        $this->assertEqualsWithDelta(109.22, (float) $response->json('data.longitude'), 0.0000001);

        $notFound = $this->withToken($token)
            ->get(self::RAFTS_ENDPOINT.'/999999')
            ->assertNotFound()
            ->assertJsonStructure(['message']);

        $notFoundMessage = (string) $notFound->json('message');
        $this->assertStringNotContainsString('The route', $notFoundMessage);
        $this->assertStringNotContainsString('App\\Models', $notFoundMessage);
    }

    public function test_farmer_can_partially_update_raft_keep_own_code_clear_coords_and_ignore_locked_fields(): void
    {
        $this->seed(CatalogSeeder::class);

        $area1 = $this->areaIdByCode('PHUONG_XUAN_DAI');
        $area2 = $this->areaIdByCode('XA_XUAN_CANH');
        [$farmer, $farm] = $this->createFarmerWithFarm('patch-raft@example.test', $area1);
        [, $otherFarm] = $this->createFarmerWithFarm('patch-raft-other@example.test', $area1);
        $token = $this->issueToken($farmer);

        $raftId = $this->insertRaft($farm->id, $area1, [
            'code' => 'BE-01',
            'name' => 'Tên cũ',
            'latitude' => 13.45,
            'longitude' => 109.22,
            'note' => 'Ghi chú cũ',
        ]);

        $response = $this->withToken($token)->patchJson(self::RAFTS_ENDPOINT.'/'.$raftId, [
            'code' => '  be-01  ',
            'name' => '  Tên mới  ',
            'area_id' => $area2,
            'latitude' => null,
            'longitude' => null,
            'note' => '   ',
            'farm_id' => $otherFarm->id,
            'status' => 'inactive',
            'location_visibility' => 'exact',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $raftId)
            ->assertJsonPath('data.farm_id', $farm->id)
            ->assertJsonPath('data.code', 'BE-01')
            ->assertJsonPath('data.name', 'Tên mới')
            ->assertJsonPath('data.area_id', $area2)
            ->assertJsonPath('data.area.code', 'XA_XUAN_CANH')
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null)
            ->assertJsonPath('data.note', null)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.location_visibility', 'area_only')
            ->assertJsonStructure(['data', 'message']);
    }

    public function test_patch_rejects_duplicate_code_within_same_farm_with_422(): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer, $farm] = $this->createFarmerWithFarm('patch-dup@example.test', $areaId);
        $token = $this->issueToken($farmer);

        $this->insertRaft($farm->id, $areaId, ['code' => 'BE-01']);
        $raftTwoId = $this->insertRaft($farm->id, $areaId, ['code' => 'BE-02']);

        $this->withToken($token)
            ->patch(self::RAFTS_ENDPOINT.'/'.$raftTwoId, ['code' => 'be-01'])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['code']]);

        $this->assertSame('BE-02', DB::table('rafts')->where('id', $raftTwoId)->value('code'));
    }

    public function test_patch_enforces_coordinate_pair_consistency(): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer, $farm] = $this->createFarmerWithFarm('patch-coords@example.test', $areaId);
        $token = $this->issueToken($farmer);

        $raftId = $this->insertRaft($farm->id, $areaId, [
            'code' => 'BE-COORD',
            'latitude' => null,
            'longitude' => null,
        ]);

        // Bè chưa có tọa độ: chỉ gửi 1 trong 2 -> 422
        $this->withToken($token)
            ->patch(self::RAFTS_ENDPOINT.'/'.$raftId, ['latitude' => 13.45])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['longitude']]);

        $this->withToken($token)
            ->patch(self::RAFTS_ENDPOINT.'/'.$raftId, ['longitude' => 109.22])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['latitude']]);

        // Gửi đủ cả cặp -> 200 (trả JSON number)
        $setPair = $this->withToken($token)
            ->patchJson(self::RAFTS_ENDPOINT.'/'.$raftId, [
                'latitude' => 13.45,
                'longitude' => 109.22,
            ])
            ->assertOk();
        $this->assertTrue(is_float($setPair->json('data.latitude')) || is_int($setPair->json('data.latitude')));
        $this->assertTrue(is_float($setPair->json('data.longitude')) || is_int($setPair->json('data.longitude')));

        // Bè đã có tọa độ: xóa 1 nửa -> 422
        $this->withToken($token)
            ->patch(self::RAFTS_ENDPOINT.'/'.$raftId, ['latitude' => null])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['latitude']]);

        $this->withToken($token)
            ->patch(self::RAFTS_ENDPOINT.'/'.$raftId, ['longitude' => null])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['longitude']]);

        // Cập nhật riêng latitude khi longitude đã tồn tại (kết quả vẫn đủ cặp) -> 200
        $this->withToken($token)
            ->patchJson(self::RAFTS_ENDPOINT.'/'.$raftId, ['latitude' => 13.5])
            ->assertOk()
            ->assertJsonPath('data.latitude', 13.5)
            ->assertJsonPath('data.longitude', 109.22);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('emptyOrLockedOnlyPatchProvider')]
    public function test_patch_rejects_empty_body_or_locked_fields_only_with_422(array $payload): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer, $farm] = $this->createFarmerWithFarm('patch-locked@example.test', $areaId);
        $token = $this->issueToken($farmer);
        $raftId = $this->insertRaft($farm->id, $areaId, ['code' => 'BE-LOCK']);

        $this->withToken($token)
            ->patch(self::RAFTS_ENDPOINT.'/'.$raftId, $payload)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function emptyOrLockedOnlyPatchProvider(): array
    {
        return [
            'empty body' => [[]],
            'only location_visibility' => [['location_visibility' => 'exact']],
            'only locked fields' => [[
                'farm_id' => 999,
                'status' => 'inactive',
                'location_visibility' => 'exact',
            ]],
        ];
    }

    public function test_farmer_can_deactivate_and_activate_own_raft_with_conflict_on_repeat(): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer, $farm] = $this->createFarmerWithFarm('toggle-raft@example.test', $areaId);
        $token = $this->issueToken($farmer);
        $raftId = $this->insertRaft($farm->id, $areaId, ['code' => 'BE-TOGGLE', 'status' => 'active']);

        $this->withToken($token)
            ->postJson(self::RAFTS_ENDPOINT.'/'.$raftId.'/deactivate')
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive')
            ->assertJsonStructure(['data', 'message']);

        $this->withToken($token)
            ->postJson(self::RAFTS_ENDPOINT.'/'.$raftId.'/deactivate')
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->withToken($token)
            ->postJson(self::RAFTS_ENDPOINT.'/'.$raftId.'/activate')
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonStructure(['data', 'message']);

        $this->withToken($token)
            ->postJson(self::RAFTS_ENDPOINT.'/'.$raftId.'/activate')
            ->assertConflict()
            ->assertJsonStructure(['message']);
    }

    public function test_delete_raft_endpoint_is_not_exposed(): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer, $farm] = $this->createFarmerWithFarm('no-delete-raft@example.test', $areaId);
        $token = $this->issueToken($farmer);
        $raftId = $this->insertRaft($farm->id, $areaId, ['code' => 'BE-NODELETE']);

        $this->withToken($token)
            ->deleteJson(self::RAFTS_ENDPOINT.'/'.$raftId)
            ->assertStatus(405);

        $row = DB::table('rafts')->where('id', $raftId)->first();
        $this->assertNotNull($row);
        $this->assertNull($row->deleted_at);
    }

    #[DataProvider('unauthenticatedEndpointProvider')]
    public function test_unauthenticated_requests_return_401_json_without_accept_header(
        string $method,
        string $uri,
    ): void {
        $this->call($method, $uri)
            ->assertUnauthorized()
            ->assertJsonStructure(['message']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unauthenticatedEndpointProvider(): array
    {
        return [
            'list' => ['GET', self::RAFTS_ENDPOINT],
            'create' => ['POST', self::RAFTS_ENDPOINT],
            'show' => ['GET', self::RAFTS_ENDPOINT.'/1'],
            'update' => ['PATCH', self::RAFTS_ENDPOINT.'/1'],
            'deactivate' => ['POST', self::RAFTS_ENDPOINT.'/1/deactivate'],
            'activate' => ['POST', self::RAFTS_ENDPOINT.'/1/activate'],
        ];
    }

    #[DataProvider('nonFarmerRoleProvider')]
    public function test_non_farmer_roles_are_forbidden_from_all_raft_endpoints(RoleCode $roleCode): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [, $farm] = $this->createFarmerWithFarm('owner-for-role-test@example.test', $areaId);
        $raftId = $this->insertRaft($farm->id, $areaId, ['code' => 'BE-ROLE']);

        $user = $this->createUser($roleCode, strtolower($roleCode->value).'-raft@example.test');
        $token = $this->issueToken($user);

        $this->withToken($token)->getJson(self::RAFTS_ENDPOINT)->assertForbidden();
        $this->withToken($token)->postJson(self::RAFTS_ENDPOINT, ['code' => 'BE-NEW', 'area_id' => $areaId])->assertForbidden();
        $this->withToken($token)->getJson(self::RAFTS_ENDPOINT.'/'.$raftId)->assertForbidden();
        $this->withToken($token)->patchJson(self::RAFTS_ENDPOINT.'/'.$raftId, ['name' => 'Hack'])->assertForbidden();
        $this->withToken($token)->postJson(self::RAFTS_ENDPOINT.'/'.$raftId.'/deactivate')->assertForbidden();
        $this->withToken($token)->postJson(self::RAFTS_ENDPOINT.'/'.$raftId.'/activate')->assertForbidden();
    }

    /**
     * @return array<string, array{0: RoleCode}>
     */
    public static function nonFarmerRoleProvider(): array
    {
        return [
            'trader' => [RoleCode::Trader],
            'customer' => [RoleCode::Customer],
            'admin' => [RoleCode::Admin],
        ];
    }

    #[DataProvider('inactiveStatusProvider')]
    public function test_inactive_farmer_accounts_are_blocked_with_403(UserStatus $status): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [$farmer, $farm] = $this->createFarmerWithFarm($status->value.'-raft-farmer@example.test', $areaId);
        $token = $this->issueToken($farmer);
        $raftId = $this->insertRaft($farm->id, $areaId, ['code' => 'BE-LOCKED']);

        $farmer->status = $status;
        $farmer->save();

        $this->withToken($token)->getJson(self::RAFTS_ENDPOINT)->assertForbidden();
        $this->withToken($token)->postJson(self::RAFTS_ENDPOINT, ['code' => 'BE-2', 'area_id' => $areaId])->assertForbidden();
        $this->withToken($token)->getJson(self::RAFTS_ENDPOINT.'/'.$raftId)->assertForbidden();
        $this->withToken($token)->patchJson(self::RAFTS_ENDPOINT.'/'.$raftId, ['name' => 'Blocked'])->assertForbidden();
        $this->withToken($token)->postJson(self::RAFTS_ENDPOINT.'/'.$raftId.'/deactivate')->assertForbidden();
        $this->withToken($token)->postJson(self::RAFTS_ENDPOINT.'/'.$raftId.'/activate')->assertForbidden();
    }

    /**
     * @return array<string, array{0: UserStatus}>
     */
    public static function inactiveStatusProvider(): array
    {
        return [
            'locked farmer' => [UserStatus::Locked],
            'pending farmer' => [UserStatus::Pending],
        ];
    }

    public function test_idor_farmer_b_cannot_view_update_deactivate_or_activate_farmer_a_raft(): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [, $farmA] = $this->createFarmerWithFarm('idor-raft-a@example.test', $areaId);
        [$farmerB] = $this->createFarmerWithFarm('idor-raft-b@example.test', $areaId);
        $tokenB = $this->issueToken($farmerB);

        $raftAId = $this->insertRaft($farmA->id, $areaId, [
            'code' => 'BE-OWNER-A',
            'name' => 'Bè của A',
            'status' => 'active',
        ]);

        $this->withToken($tokenB)
            ->getJson(self::RAFTS_ENDPOINT.'/'.$raftAId)
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->withToken($tokenB)
            ->patchJson(self::RAFTS_ENDPOINT.'/'.$raftAId, ['name' => 'Chiếm quyền'])
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->withToken($tokenB)
            ->postJson(self::RAFTS_ENDPOINT.'/'.$raftAId.'/deactivate')
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->withToken($tokenB)
            ->postJson(self::RAFTS_ENDPOINT.'/'.$raftAId.'/activate')
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $row = DB::table('rafts')->where('id', $raftAId)->first();
        $this->assertNotNull($row);
        $this->assertSame('Bè của A', $row->name);
        $this->assertSame('active', $row->status);
    }

    /**
     * BR24, NFR15, AC18: Phân tách tuyệt đối giữa RaftOwnerResource và RaftPublicSummaryResource.
     */
    public function test_raft_public_summary_resource_never_exposes_private_coordinates_or_internal_fields(): void
    {
        $raftModelClass = Raft::class;
        $ownerResourceClass = RaftOwnerResource::class;
        $publicResourceClass = RaftPublicSummaryResource::class;

        $this->assertTrue(class_exists($raftModelClass));
        $this->assertTrue(class_exists($ownerResourceClass));
        $this->assertTrue(class_exists($publicResourceClass));

        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        [, $farm] = $this->createFarmerWithFarm('privacy-raft@example.test', $areaId);
        $raftId = $this->insertRaft($farm->id, $areaId, [
            'code' => 'BE-PRIV',
            'name' => 'Bè riêng tư',
            'latitude' => 13.4512345,
            'longitude' => 109.2234567,
            'note' => 'Ghi chú nội bộ của chủ hộ',
        ]);

        $raft = $raftModelClass::query()->with('area')->findOrFail($raftId);
        $request = Request::create('/api/v1/farmer/rafts/'.$raftId, 'GET');

        /** @var array<string, mixed> $ownerData */
        $ownerData = (new $ownerResourceClass($raft))->resolve($request);
        $this->assertArrayHasKey('latitude', $ownerData);
        $this->assertArrayHasKey('longitude', $ownerData);
        $this->assertArrayHasKey('location_visibility', $ownerData);
        $this->assertArrayHasKey('note', $ownerData);
        $this->assertArrayNotHasKey('deleted_at', $ownerData);
        $this->assertEqualsWithDelta(13.4512345, (float) $ownerData['latitude'], 0.0000001);
        $this->assertEqualsWithDelta(109.2234567, (float) $ownerData['longitude'], 0.0000001);

        /** @var array<string, mixed> $publicData */
        $publicData = (new $publicResourceClass($raft))->resolve($request);
        $this->assertSame(['id', 'code', 'name', 'area_id', 'area', 'status'], array_keys($publicData));
        $this->assertSame('PHUONG_XUAN_DAI', $publicData['area']['code']);
        $this->assertArrayNotHasKey('latitude', $publicData);
        $this->assertArrayNotHasKey('longitude', $publicData);
        $this->assertArrayNotHasKey('location_visibility', $publicData);
        $this->assertArrayNotHasKey('note', $publicData);
        $this->assertArrayNotHasKey('deleted_at', $publicData);
        $this->assertArrayNotHasKey('farm_id', $publicData);
    }

    private function areaIdByCode(string $code): int
    {
        return (int) Area::query()
            ->where('code', $code)
            ->value('id');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertRaft(int $farmId, int $areaId, array $overrides = []): int
    {
        $now = now();

        return (int) DB::table('rafts')->insertGetId(array_merge([
            'farm_id' => $farmId,
            'code' => 'BE-01',
            'name' => 'Bè mẫu',
            'area_id' => $areaId,
            'latitude' => null,
            'longitude' => null,
            'location_visibility' => 'area_only',
            'status' => 'active',
            'note' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $overrides));
    }

    /**
     * @return array{0: User, 1: Farm}
     */
    private function createFarmerWithFarm(string $email, int $areaId): array
    {
        $farmer = $this->createUser(RoleCode::Farmer, $email);

        $farm = new Farm([
            'name' => 'Hộ nuôi '.$email,
            'representative_name' => 'Nguyễn Văn Đại Diện',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Unsubmitted;
        $farm->verified_at = null;
        $farm->save();

        return [$farmer, $farm];
    }

    private function createUser(RoleCode $roleCode, string $email): User
    {
        $user = new User([
            'full_name' => 'Raft Test '.$roleCode->value,
            'email' => $email,
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()
            ->where('code', $roleCode->value)
            ->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }

    private function issueToken(User $user): string
    {
        return $user->createToken('test-device')->plainTextToken;
    }
}
