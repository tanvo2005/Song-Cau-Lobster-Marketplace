<?php

declare(strict_types=1);

namespace Tests\Feature\Farm;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FarmApiTest extends TestCase
{
    use RefreshDatabase;

    private const FARM_ENDPOINT = '/api/v1/farmer/farm';

    public function test_farmer_without_farm_receives_404_on_get_and_patch(): void
    {
        $farmer = $this->createUser(RoleCode::Farmer, 'no-farm@example.test');
        $token = $this->issueToken($farmer);

        $this->withToken($token)
            ->getJson(self::FARM_ENDPOINT)
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'Chưa khai báo hồ sơ hộ nuôi.',
            ]);

        $this->withToken($token)
            ->patchJson(self::FARM_ENDPOINT, [
                'name' => 'Hộ nuôi Chưa Tạo',
            ])
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'Chưa khai báo hồ sơ hộ nuôi.',
            ]);
    }

    /**
     * AC03, FR07, FR12: Hộ nuôi khai báo hồ sơ lần đầu, chuẩn hóa SĐT và bỏ qua trường nội bộ.
     */
    public function test_farmer_can_create_farm_normalizes_phone_and_ignores_protected_fields(): void
    {
        $this->seed(CatalogSeeder::class);

        $farmer = $this->createUser(RoleCode::Farmer, 'create-farm@example.test');
        $otherFarmer = $this->createUser(RoleCode::Farmer, 'other-owner@example.test');
        $token = $this->issueToken($farmer);
        $area = Area::query()->where('code', 'PHUONG_XUAN_DAI')->firstOrFail();

        $response = $this->withToken($token)->postJson(self::FARM_ENDPOINT, [
            'name' => '  Hộ nuôi Tôm hùm Xuân Đài  ',
            'representative_name' => '  Nguyễn Văn Hải  ',
            'phone' => '0905 123.456',
            'address' => '  Khu phố Phú Mỹ, Phường Xuân Đài  ',
            'area_id' => $area->id,
            'description' => '  Chuyên nuôi tôm hùm xanh thương phẩm  ',
            'owner_user_id' => $otherFarmer->id,
            'verification_status' => 'verified',
            'verified_at' => '2026-01-01 00:00:00',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'representative_name',
                    'phone',
                    'address',
                    'area_id',
                    'area' => ['id', 'code', 'name', 'level'],
                    'description',
                    'verification_status',
                    'verified_at',
                    'created_at',
                    'updated_at',
                ],
                'message',
            ])
            ->assertJsonPath('data.name', 'Hộ nuôi Tôm hùm Xuân Đài')
            ->assertJsonPath('data.representative_name', 'Nguyễn Văn Hải')
            ->assertJsonPath('data.phone', '0905123456')
            ->assertJsonPath('data.address', 'Khu phố Phú Mỹ, Phường Xuân Đài')
            ->assertJsonPath('data.area_id', $area->id)
            ->assertJsonPath('data.area.code', 'PHUONG_XUAN_DAI')
            ->assertJsonPath('data.area.name', 'Phường Xuân Đài')
            ->assertJsonPath('data.area.level', 'ward')
            ->assertJsonPath('data.description', 'Chuyên nuôi tôm hùm xanh thương phẩm')
            ->assertJsonPath('data.verification_status', 'unsubmitted')
            ->assertJsonPath('data.verified_at', null)
            ->assertJsonMissingPath('data.deleted_at');

        $stored = DB::table('farms')->where('owner_user_id', $farmer->id)->first();

        $this->assertNotNull($stored);
        $this->assertSame($farmer->id, (int) $stored->owner_user_id);
        $this->assertSame('unsubmitted', $stored->verification_status);
        $this->assertNull($stored->verified_at);
        $this->assertSame(0, DB::table('farms')->where('owner_user_id', $otherFarmer->id)->count());
    }

    public function test_farmer_cannot_create_second_farm_and_receives_409(): void
    {
        $this->seed(CatalogSeeder::class);

        $farmer = $this->createUser(RoleCode::Farmer, 'duplicate-farm@example.test');
        $token = $this->issueToken($farmer);
        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');

        $this->insertFarm($farmer->id, $areaId);

        $this->withToken($token)
            ->postJson(self::FARM_ENDPOINT, $this->validFarmPayload($areaId))
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertSame(1, DB::table('farms')->where('owner_user_id', $farmer->id)->count());
    }

    public function test_farmer_can_view_own_farm_with_area_summary(): void
    {
        $this->seed(CatalogSeeder::class);

        $farmer = $this->createUser(RoleCode::Farmer, 'view-farm@example.test');
        $token = $this->issueToken($farmer);
        $areaId = $this->areaIdByCode('PHUONG_SONG_CAU');
        $farmId = $this->insertFarm($farmer->id, $areaId, [
            'name' => 'Hộ nuôi Vịnh Xuân Đài',
            'description' => 'Mô tả ban đầu',
        ]);

        $this->withToken($token)
            ->getJson(self::FARM_ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.id', $farmId)
            ->assertJsonPath('data.name', 'Hộ nuôi Vịnh Xuân Đài')
            ->assertJsonPath('data.area_id', $areaId)
            ->assertJsonPath('data.area.code', 'PHUONG_SONG_CAU')
            ->assertJsonPath('data.area.name', 'Phường Sông Cầu')
            ->assertJsonPath('data.area.level', 'ward')
            ->assertJsonPath('data.verification_status', 'unsubmitted')
            ->assertJsonPath('data.verified_at', null)
            ->assertJsonMissingPath('data.deleted_at');
    }

    public function test_farmer_can_partially_update_own_farm_clear_description_and_ignore_protected_fields(): void
    {
        $this->seed(CatalogSeeder::class);

        $farmer = $this->createUser(RoleCode::Farmer, 'patch-farm@example.test');
        $otherFarmer = $this->createUser(RoleCode::Farmer, 'patch-other@example.test');
        $token = $this->issueToken($farmer);

        $oldAreaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        $newAreaId = $this->areaIdByCode('XA_XUAN_CANH');

        $farmId = $this->insertFarm($farmer->id, $oldAreaId, [
            'name' => 'Hộ nuôi Cũ',
            'representative_name' => 'Trần Văn B',
            'phone' => '0905111222',
            'address' => 'Địa chỉ cũ, Phường Xuân Đài',
            'description' => 'Mô tả cũ',
        ]);
        $otherFarmId = $this->insertFarm($otherFarmer->id, $oldAreaId, [
            'name' => 'Hộ nuôi Khác',
        ]);

        $response = $this->withToken($token)->patchJson(self::FARM_ENDPOINT, [
            'farm_id' => $otherFarmId,
            'name' => '  Hộ nuôi Đã Cập Nhật  ',
            'phone' => '+84-905-654-321',
            'area_id' => $newAreaId,
            'description' => '   ',
            'owner_user_id' => $otherFarmer->id,
            'verification_status' => 'verified',
            'verified_at' => '2026-01-01 00:00:00',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $farmId)
            ->assertJsonPath('data.name', 'Hộ nuôi Đã Cập Nhật')
            ->assertJsonPath('data.representative_name', 'Trần Văn B')
            ->assertJsonPath('data.phone', '+84905654321')
            ->assertJsonPath('data.address', 'Địa chỉ cũ, Phường Xuân Đài')
            ->assertJsonPath('data.area_id', $newAreaId)
            ->assertJsonPath('data.area.code', 'XA_XUAN_CANH')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.verification_status', 'unsubmitted')
            ->assertJsonPath('data.verified_at', null)
            ->assertJsonStructure(['data', 'message']);

        $updated = DB::table('farms')->where('id', $farmId)->first();
        $untouchedOther = DB::table('farms')->where('id', $otherFarmId)->first();

        $this->assertNotNull($updated);
        $this->assertSame($farmer->id, (int) $updated->owner_user_id);
        $this->assertSame('unsubmitted', $updated->verification_status);
        $this->assertNull($updated->verified_at);
        $this->assertNull($updated->description);

        $this->assertNotNull($untouchedOther);
        $this->assertSame('Hộ nuôi Khác', $untouchedOther->name);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('emptyOrProtectedOnlyPatchProvider')]
    public function test_patch_rejects_empty_body_or_protected_fields_only_with_422(array $payload): void
    {
        $this->seed(CatalogSeeder::class);

        $farmer = $this->createUser(RoleCode::Farmer, 'empty-patch@example.test');
        $token = $this->issueToken($farmer);
        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        $this->insertFarm($farmer->id, $areaId);

        $this->withToken($token)
            ->patch(self::FARM_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function emptyOrProtectedOnlyPatchProvider(): array
    {
        return [
            'empty body' => [[]],
            'only verification_status' => [['verification_status' => 'verified']],
            'only protected and unknown fields' => [[
                'owner_user_id' => 999,
                'verification_status' => 'verified',
                'verified_at' => '2026-01-01 00:00:00',
                'farm_id' => 123,
            ]],
        ];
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

        $farmer = $this->createUser(RoleCode::Farmer, 'invalid-store@example.test');
        $token = $this->issueToken($farmer);
        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');

        $payload = array_merge($this->validFarmPayload($areaId), $overrides);

        $this->withToken($token)
            ->post(self::FARM_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$errorField]]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidStorePayloadProvider(): array
    {
        return [
            'missing name' => [['name' => ''], 'name'],
            'name too short' => [['name' => 'A'], 'name'],
            'name too long' => [['name' => str_repeat('a', 161)], 'name'],
            'representative_name too short' => [['representative_name' => 'A'], 'representative_name'],
            'representative_name too long' => [['representative_name' => str_repeat('b', 121)], 'representative_name'],
            'invalid phone format' => [['phone' => '12345'], 'phone'],
            'phone with letters' => [['phone' => '0905abc123'], 'phone'],
            'address too short' => [['address' => '1234'], 'address'],
            'address too long' => [['address' => str_repeat('c', 256)], 'address'],
            'description too long' => [['description' => str_repeat('d', 2001)], 'description'],
            'non-existent area_id' => [['area_id' => 999999], 'area_id'],
        ];
    }

    public function test_store_and_patch_reject_inactive_area_with_422(): void
    {
        $this->seed(CatalogSeeder::class);

        $farmer = $this->createUser(RoleCode::Farmer, 'inactive-area@example.test');
        $token = $this->issueToken($farmer);
        $activeAreaId = $this->areaIdByCode('PHUONG_XUAN_DAI');

        $inactiveAreaId = DB::table('areas')->insertGetId([
            'code' => 'INACTIVE_FARM_AREA',
            'name' => 'Khu vực ngừng hoạt động',
            'level' => 'ward',
            'parent_id' => null,
            'latitude' => null,
            'longitude' => null,
            'sort_order' => 99,
            'is_active' => 0,
        ]);

        $this->withToken($token)
            ->post(self::FARM_ENDPOINT, $this->validFarmPayload($inactiveAreaId))
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['area_id']]);

        $this->insertFarm($farmer->id, $activeAreaId);

        $this->withToken($token)
            ->patch(self::FARM_ENDPOINT, ['area_id' => $inactiveAreaId])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['area_id']]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPatchPayloadProvider')]
    public function test_patch_rejects_invalid_field_values_with_422(
        array $payload,
        string $errorField,
    ): void {
        $this->seed(CatalogSeeder::class);

        $farmer = $this->createUser(RoleCode::Farmer, 'invalid-patch@example.test');
        $token = $this->issueToken($farmer);
        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        $farmId = $this->insertFarm($farmer->id, $areaId, ['name' => 'Tên gốc']);

        $this->withToken($token)
            ->patch(self::FARM_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$errorField]]);

        $this->assertSame('Tên gốc', DB::table('farms')->where('id', $farmId)->value('name'));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPatchPayloadProvider(): array
    {
        return [
            'name too short' => [['name' => 'A'], 'name'],
            'representative_name too long' => [['representative_name' => str_repeat('x', 121)], 'representative_name'],
            'invalid phone' => [['phone' => '0123'], 'phone'],
            'address too short' => [['address' => '1234'], 'address'],
            'description too long' => [['description' => str_repeat('z', 2001)], 'description'],
            'non-existent area_id' => [['area_id' => 999999], 'area_id'],
        ];
    }

    #[DataProvider('farmMethodProvider')]
    public function test_unauthenticated_requests_return_401_json_without_accept_header(string $method): void
    {
        $this->call($method, self::FARM_ENDPOINT)
            ->assertUnauthorized()
            ->assertJsonStructure(['message']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function farmMethodProvider(): array
    {
        return [
            'GET' => ['GET'],
            'POST' => ['POST'],
            'PATCH' => ['PATCH'],
        ];
    }

    #[DataProvider('nonFarmerRoleProvider')]
    public function test_non_farmer_roles_are_forbidden_from_farm_endpoints(RoleCode $roleCode): void
    {
        $this->seed(CatalogSeeder::class);

        $user = $this->createUser($roleCode, strtolower($roleCode->value).'-farm@example.test');
        $token = $this->issueToken($user);
        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');

        $this->withToken($token)
            ->getJson(self::FARM_ENDPOINT)
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->withToken($token)
            ->postJson(self::FARM_ENDPOINT, $this->validFarmPayload($areaId))
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->withToken($token)
            ->patchJson(self::FARM_ENDPOINT, ['name' => 'Không được phép'])
            ->assertForbidden()
            ->assertJsonStructure(['message']);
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

        $farmer = $this->createUser(RoleCode::Farmer, $status->value.'-farmer@example.test');
        $token = $this->issueToken($farmer);
        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');

        $farmer->status = $status;
        $farmer->save();

        $this->withToken($token)
            ->getJson(self::FARM_ENDPOINT)
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->withToken($token)
            ->postJson(self::FARM_ENDPOINT, $this->validFarmPayload($areaId))
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->withToken($token)
            ->patchJson(self::FARM_ENDPOINT, ['name' => 'Tài khoản bị khóa'])
            ->assertForbidden()
            ->assertJsonStructure(['message']);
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

    public function test_idor_farmer_b_cannot_view_or_modify_farmer_a_farm(): void
    {
        $this->seed(CatalogSeeder::class);

        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        $farmerA = $this->createUser(RoleCode::Farmer, 'farmer-a@example.test');
        $farmerB = $this->createUser(RoleCode::Farmer, 'farmer-b@example.test');

        $farmAId = $this->insertFarm($farmerA->id, $areaId, [
            'name' => 'Hộ nuôi Farmer A',
            'phone' => '0905000111',
        ]);

        $tokenB = $this->issueToken($farmerB);

        // Farmer B chưa có hồ sơ: truyền farm_id của Farmer A vẫn phải nhận 404, không lộ dữ liệu Farmer A
        $this->withToken($tokenB)
            ->getJson(self::FARM_ENDPOINT.'?farm_id='.$farmAId)
            ->assertNotFound()
            ->assertExactJson(['message' => 'Chưa khai báo hồ sơ hộ nuôi.']);

        $this->withToken($tokenB)
            ->patchJson(self::FARM_ENDPOINT, [
                'farm_id' => $farmAId,
                'name' => 'Cố tình ghi đè hộ A',
            ])
            ->assertNotFound()
            ->assertExactJson(['message' => 'Chưa khai báo hồ sơ hộ nuôi.']);

        // Farmer B tạo hồ sơ riêng rồi gửi farm_id của Farmer A: chỉ được xem/sửa hồ sơ của chính B
        $farmBId = $this->insertFarm($farmerB->id, $areaId, [
            'name' => 'Hộ nuôi Farmer B',
        ]);

        $this->withToken($tokenB)
            ->getJson(self::FARM_ENDPOINT.'?farm_id='.$farmAId)
            ->assertOk()
            ->assertJsonPath('data.id', $farmBId)
            ->assertJsonPath('data.name', 'Hộ nuôi Farmer B');

        $this->withToken($tokenB)
            ->patchJson(self::FARM_ENDPOINT, [
                'farm_id' => $farmAId,
                'name' => 'Hộ nuôi Farmer B đã sửa',
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $farmBId)
            ->assertJsonPath('data.name', 'Hộ nuôi Farmer B đã sửa');

        $farmARow = DB::table('farms')->where('id', $farmAId)->first();
        $this->assertNotNull($farmARow);
        $this->assertSame('Hộ nuôi Farmer A', $farmARow->name);
        $this->assertSame('0905000111', $farmARow->phone);
    }

    public function test_delete_farm_endpoint_is_not_exposed(): void
    {
        $this->seed(CatalogSeeder::class);

        $farmer = $this->createUser(RoleCode::Farmer, 'no-delete@example.test');
        $token = $this->issueToken($farmer);
        $areaId = $this->areaIdByCode('PHUONG_XUAN_DAI');
        $farmId = $this->insertFarm($farmer->id, $areaId);

        $this->withToken($token)
            ->deleteJson(self::FARM_ENDPOINT)
            ->assertStatus(405);

        $farmRow = DB::table('farms')->where('id', $farmId)->first();
        $this->assertNotNull($farmRow);
        $this->assertNull($farmRow->deleted_at);
    }

    private function areaIdByCode(string $code): int
    {
        return (int) Area::query()
            ->where('code', $code)
            ->value('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function validFarmPayload(int $areaId): array
    {
        return [
            'name' => 'Hộ nuôi Tôm hùm Sông Cầu',
            'representative_name' => 'Nguyễn Văn Minh',
            'phone' => '0905123456',
            'address' => 'Khu phố 2, Phường Xuân Đài',
            'area_id' => $areaId,
            'description' => 'Cơ sở nuôi tôm hùm lồng bè truyền thống',
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertFarm(int $ownerUserId, int $areaId, array $overrides = []): int
    {
        $now = now();

        return (int) DB::table('farms')->insertGetId(array_merge([
            'owner_user_id' => $ownerUserId,
            'name' => 'Hộ nuôi Mẫu',
            'representative_name' => 'Nguyễn Văn Mẫu',
            'phone' => '0905123456',
            'address' => 'Thôn 1, Phường Xuân Đài',
            'area_id' => $areaId,
            'description' => 'Mô tả hộ nuôi mẫu',
            'verification_status' => 'unsubmitted',
            'verified_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $overrides));
    }

    private function createUser(RoleCode $roleCode, string $email): User
    {
        $user = new User([
            'full_name' => 'Farm Test '.$roleCode->value,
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
