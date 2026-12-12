<?php

declare(strict_types=1);

namespace Tests\Feature\Map;

use App\Enums\AreaLevel;
use App\Enums\FarmVerificationStatus;
use App\Enums\RaftLocationVisibility;
use App\Enums\RaftStatus;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Farm;
use App\Models\LobsterSpecies;
use App\Models\Raft;
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PublicMapAreasApiTest extends TestCase
{
    use RefreshDatabase;

    private const MAP_AREAS_ENDPOINT = '/api/v1/map/areas';

    /**
     * Yêu cầu 1–5, 24: Guest và mọi vai trò (FARMER, TRADER, CUSTOMER, ADMIN) đều truy cập được
     * và nhận cùng cấu trúc + cùng payload (stateless, không phụ thuộc user đăng nhập).
     */
    public function test_map_areas_is_accessible_by_guest_and_all_roles_with_identical_payload(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('map-farmer@example.test', $catalog['area1']);
        $trader = $this->createUserWithRole('map-trader@example.test', RoleCode::Trader);
        $customer = $this->createUserWithRole('map-customer@example.test', RoleCode::Customer);
        $admin = $this->createUserWithRole('map-admin@example.test', RoleCode::Admin);

        $this->insertListing($farm->id, $catalog, [
            'area_id' => $catalog['area1'],
            'available_quantity_kg' => '125.500',
            'status' => 'open',
        ]);

        $guestResponse = $this->getJson(self::MAP_AREAS_ENDPOINT)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'code',
                        'name',
                        'level',
                        'sort_order',
                        'latitude',
                        'longitude',
                        'open_listings_count',
                        'total_available_quantity_kg',
                        'verified_farms_count',
                    ],
                ],
                'meta' => [
                    'location_precision',
                    'total_areas',
                    'total_open_listings',
                ],
            ]);

        $guestPayload = $guestResponse->json();
        $this->assertSame('area_only', $guestPayload['meta']['location_precision']);

        foreach ([$farmer, $trader, $customer, $admin] as $user) {
            Auth::forgetGuards();
            $token = $user->createToken('test-map-areas')->plainTextToken;

            $rolePayload = $this->withToken($token)
                ->getJson(self::MAP_AREAS_ENDPOINT)
                ->assertOk()
                ->json();

            $this->assertSame($guestPayload, $rolePayload);
        }
    }

    /**
     * Yêu cầu 6–8, 21, 22: Chỉ trả khu vực is_active = 1, sắp xếp sort_order ASC, id ASC,
     * không trả trường is_active; meta.total_areas và meta.total_open_listings tính động từ DB.
     */
    public function test_map_areas_returns_only_active_areas_sorted_by_sort_order_and_id_without_is_active(): void
    {
        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('map-sort@example.test', $catalog['area1']);

        // Thêm 1 khu vực active trùng sort_order = 2 để kiểm tra tiêu chí phụ id ASC.
        $sameOrderAreaId = (int) DB::table('areas')->insertGetId([
            'parent_id' => null,
            'code' => 'XA_TEST_ORDER_2',
            'name' => 'Xã Kiểm Thử Thứ Tự',
            'level' => AreaLevel::Ward->value,
            'latitude' => null,
            'longitude' => null,
            'sort_order' => 2,
            'is_active' => 1,
        ]);

        // Thêm 1 khu vực is_active = 0 có tin open bên trong để đảm bảo bị loại khỏi data và meta.
        $inactiveAreaId = (int) DB::table('areas')->insertGetId([
            'parent_id' => null,
            'code' => 'XA_INACTIVE_TEST',
            'name' => 'Xã Đã Ngừng Hoạt Động',
            'level' => AreaLevel::Ward->value,
            'latitude' => null,
            'longitude' => null,
            'sort_order' => 1,
            'is_active' => 0,
        ]);

        $this->insertListing($farm->id, $catalog, ['area_id' => $catalog['area1'], 'status' => 'open']);
        $this->insertListing($farm->id, $catalog, ['area_id' => $sameOrderAreaId, 'status' => 'open']);
        $this->insertListing($farm->id, $catalog, ['area_id' => $inactiveAreaId, 'status' => 'open']);

        $response = $this->getJson(self::MAP_AREAS_ENDPOINT)->assertOk();

        /** @var list<array<string, mixed>> $areas */
        $areas = $response->json('data');
        $this->assertCount(6, $areas);

        $expectedCodes = [
            'PHUONG_XUAN_DAI',
            'PHUONG_SONG_CAU',
            'XA_TEST_ORDER_2',
            'XA_XUAN_THO',
            'XA_XUAN_CANH',
            'XA_XUAN_LOC',
        ];
        $this->assertSame($expectedCodes, array_column($areas, 'code'));

        foreach ($areas as $area) {
            $this->assertArrayNotHasKey('is_active', $area);
            $this->assertNotSame($inactiveAreaId, $area['id']);
        }

        $this->assertSame('area_only', $response->json('meta.location_precision'));
        $this->assertSame(6, $response->json('meta.total_areas'));
        $this->assertSame(2, $response->json('meta.total_open_listings'));
        $this->assertSame(
            array_sum(array_column($areas, 'open_listings_count')),
            $response->json('meta.total_open_listings')
        );
    }

    /**
     * Khi không có khu vực active nào trong DB, trả data rỗng và meta tính động bằng 0.
     */
    public function test_map_areas_returns_empty_data_and_zero_meta_when_no_active_areas_exist(): void
    {
        $this->getJson(self::MAP_AREAS_ENDPOINT)
            ->assertOk()
            ->assertExactJson([
                'data' => [],
                'meta' => [
                    'location_precision' => 'area_only',
                    'total_areas' => 0,
                    'total_open_listings' => 0,
                ],
            ]);
    }

    /**
     * Yêu cầu 9–12, 22: Khu vực không có tin trả 0 / "0.000" / 0;
     * chỉ tính tin open chưa xóa mềm thuộc farm chưa xóa mềm; loại 6 trạng thái còn lại và soft-delete.
     */
    public function test_map_areas_counts_only_open_non_deleted_listings_from_active_farms_and_defaults_empty_areas(): void
    {
        $catalog = $this->seedCatalog();
        [, $activeFarm] = $this->createFarmerWithFarm('map-active-farm@example.test', $catalog['area1']);
        [, $deletedFarm] = $this->createFarmerWithFarm('map-deleted-farm@example.test', $catalog['area1']);
        DB::table('farms')->where('id', $deletedFarm->id)->update(['deleted_at' => now()]);

        // 2 tin open hợp lệ tại area1.
        $this->insertListing($activeFarm->id, $catalog, [
            'area_id' => $catalog['area1'],
            'available_quantity_kg' => '50.250',
            'status' => 'open',
        ]);
        $this->insertListing($activeFarm->id, $catalog, [
            'area_id' => $catalog['area1'],
            'available_quantity_kg' => '25.500',
            'status' => 'open',
        ]);

        // 6 trạng thái không phải open đều phải bị loại.
        foreach (['draft', 'pending_review', 'sold_out', 'rejected', 'hidden', 'closed'] as $nonOpenStatus) {
            $this->insertListing($activeFarm->id, $catalog, [
                'area_id' => $catalog['area1'],
                'available_quantity_kg' => '99.000',
                'status' => $nonOpenStatus,
            ]);
        }

        // Tin open bị soft-delete phải bị loại.
        $this->insertListing($activeFarm->id, $catalog, [
            'area_id' => $catalog['area1'],
            'available_quantity_kg' => '88.000',
            'status' => 'open',
            'deleted_at' => now(),
        ]);

        // Tin open thuộc farm đã soft-delete phải bị loại.
        $this->insertListing($deletedFarm->id, $catalog, [
            'area_id' => $catalog['area1'],
            'available_quantity_kg' => '77.000',
            'status' => 'open',
        ]);

        // Tin open không hợp lệ tại area2 (thuộc farm soft-delete) không được làm area2 khác 0.
        $this->insertListing($deletedFarm->id, $catalog, [
            'area_id' => $catalog['area2'],
            'available_quantity_kg' => '66.000',
            'status' => 'open',
        ]);

        $response = $this->getJson(self::MAP_AREAS_ENDPOINT)->assertOk();

        /** @var list<array<string, mixed>> $areas */
        $areas = $response->json('data');
        $byCode = $this->indexByCode($areas);

        $this->assertSame(2, $byCode['PHUONG_XUAN_DAI']['open_listings_count']);
        $this->assertSame('75.750', $byCode['PHUONG_XUAN_DAI']['total_available_quantity_kg']);
        $this->assertSame(1, $byCode['PHUONG_XUAN_DAI']['verified_farms_count']);

        // Các khu vực còn lại không có tin open hợp lệ phải trả về 0, "0.000", 0.
        foreach (['PHUONG_SONG_CAU', 'XA_XUAN_THO', 'XA_XUAN_CANH', 'XA_XUAN_LOC'] as $emptyCode) {
            $this->assertSame(0, $byCode[$emptyCode]['open_listings_count']);
            $this->assertSame('0.000', $byCode[$emptyCode]['total_available_quantity_kg']);
            $this->assertSame(0, $byCode[$emptyCode]['verified_farms_count']);
        }

        $this->assertSame(5, $response->json('meta.total_areas'));
        $this->assertSame(2, $response->json('meta.total_open_listings'));
    }

    /**
     * Yêu cầu 13, 24: Tính tổng available_quantity_kg chính xác theo DECIMAL(12,3) dạng string,
     * không mất độ chính xác dấu phẩy động (0.100 + 0.200 = "0.300", cộng lẻ phần nghìn).
     */
    public function test_map_areas_sums_available_quantity_kg_with_exact_decimal_precision_and_strict_types(): void
    {
        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('map-decimal@example.test', $catalog['area1']);

        foreach (['0.100', '0.200'] as $qty) {
            $this->insertListing($farm->id, $catalog, [
                'area_id' => $catalog['area1'],
                'expected_quantity_kg' => '10.000',
                'available_quantity_kg' => $qty,
                'status' => 'open',
            ]);
        }

        foreach (['10.125', '20.375', '0.005', '999.495'] as $qty) {
            $this->insertListing($farm->id, $catalog, [
                'area_id' => $catalog['area2'],
                'expected_quantity_kg' => '1000.000',
                'available_quantity_kg' => $qty,
                'status' => 'open',
            ]);
        }

        $response = $this->getJson(self::MAP_AREAS_ENDPOINT)->assertOk();

        /** @var list<array<string, mixed>> $areas */
        $areas = $response->json('data');
        $byCode = $this->indexByCode($areas);

        $area1 = $byCode['PHUONG_XUAN_DAI'];
        $area2 = $byCode['PHUONG_SONG_CAU'];

        $this->assertSame('0.300', $area1['total_available_quantity_kg']);
        $this->assertSame('1030.000', $area2['total_available_quantity_kg']);

        // Kiểm tra chặt kiểu dữ liệu của mọi trường.
        $this->assertIsInt($area1['id']);
        $this->assertIsString($area1['code']);
        $this->assertIsString($area1['name']);
        $this->assertIsString($area1['level']);
        $this->assertIsInt($area1['sort_order']);
        $this->assertNull($area1['latitude']);
        $this->assertNull($area1['longitude']);
        $this->assertIsInt($area1['open_listings_count']);
        $this->assertIsString($area1['total_available_quantity_kg']);
        $this->assertIsInt($area1['verified_farms_count']);

        $this->assertIsString($response->json('meta.location_precision'));
        $this->assertIsInt($response->json('meta.total_areas'));
        $this->assertIsInt($response->json('meta.total_open_listings'));
        $this->assertSame(6, $response->json('meta.total_open_listings'));
    }

    /**
     * Yêu cầu 14–17: verified_farms_count đếm DISTINCT hộ nuôi verified chưa xóa mềm
     * có ít nhất 1 tin open hợp lệ tại đúng khu vực; không đếm trùng, không đếm hộ chưa xác minh,
     * hộ đã xóa mềm, hay hộ verified không có tin open.
     */
    public function test_map_areas_counts_distinct_verified_farms_with_open_listings_per_area(): void
    {
        $catalog = $this->seedCatalog();

        // Hộ 1 (verified): có 3 tin open tại area1 và 1 tin open tại area2 -> tính 1 ở area1, 1 ở area2.
        [, $verifiedFarm1] = $this->createFarmerWithFarm(
            'map-verif-1@example.test',
            $catalog['area1'],
            [],
            FarmVerificationStatus::Verified
        );
        // Hộ 2 (verified): có 1 tin open tại area1 -> tổng verified_farms_count tại area1 = 2.
        [, $verifiedFarm2] = $this->createFarmerWithFarm(
            'map-verif-2@example.test',
            $catalog['area1'],
            [],
            FarmVerificationStatus::Verified
        );
        // Hộ 3 (verified): chỉ có tin draft và closed tại area1 -> KHÔNG được đếm.
        [, $verifiedNoOpenFarm] = $this->createFarmerWithFarm(
            'map-verif-noopen@example.test',
            $catalog['area1'],
            [],
            FarmVerificationStatus::Verified
        );
        // Hộ 4 (verified, nhưng soft-deleted): có tin open tại area1 -> KHÔNG được đếm.
        [, $verifiedDeletedFarm] = $this->createFarmerWithFarm(
            'map-verif-deleted@example.test',
            $catalog['area1'],
            [],
            FarmVerificationStatus::Verified
        );
        DB::table('farms')->where('id', $verifiedDeletedFarm->id)->update(['deleted_at' => now()]);

        // Các hộ chưa xác minh (unsubmitted, pending, rejected): có tin open tại area1
        // -> tin vẫn tính vào open_listings_count và sản lượng, nhưng KHÔNG tính vào verified_farms_count.
        [, $unsubmittedFarm] = $this->createFarmerWithFarm(
            'map-unsub@example.test',
            $catalog['area1'],
            [],
            FarmVerificationStatus::Unsubmitted
        );
        [, $pendingFarm] = $this->createFarmerWithFarm(
            'map-pending@example.test',
            $catalog['area1'],
            [],
            FarmVerificationStatus::Pending
        );
        [, $rejectedFarm] = $this->createFarmerWithFarm(
            'map-rejected@example.test',
            $catalog['area1'],
            [],
            FarmVerificationStatus::Rejected
        );

        // 3 tin open của verifiedFarm1 tại area1 + 1 tin open tại area2.
        $this->insertListing($verifiedFarm1->id, $catalog, ['area_id' => $catalog['area1'], 'available_quantity_kg' => '10.000', 'status' => 'open']);
        $this->insertListing($verifiedFarm1->id, $catalog, ['area_id' => $catalog['area1'], 'available_quantity_kg' => '20.000', 'status' => 'open']);
        $this->insertListing($verifiedFarm1->id, $catalog, ['area_id' => $catalog['area1'], 'available_quantity_kg' => '30.000', 'status' => 'open']);
        $this->insertListing($verifiedFarm1->id, $catalog, ['area_id' => $catalog['area2'], 'available_quantity_kg' => '40.000', 'status' => 'open']);

        // 1 tin open của verifiedFarm2 tại area1.
        $this->insertListing($verifiedFarm2->id, $catalog, ['area_id' => $catalog['area1'], 'available_quantity_kg' => '15.000', 'status' => 'open']);

        // Tin không open của verifiedNoOpenFarm.
        $this->insertListing($verifiedNoOpenFarm->id, $catalog, ['area_id' => $catalog['area1'], 'available_quantity_kg' => '50.000', 'status' => 'draft']);
        $this->insertListing($verifiedNoOpenFarm->id, $catalog, ['area_id' => $catalog['area1'], 'available_quantity_kg' => '50.000', 'status' => 'closed']);

        // Tin open của verifiedDeletedFarm.
        $this->insertListing($verifiedDeletedFarm->id, $catalog, ['area_id' => $catalog['area1'], 'available_quantity_kg' => '99.000', 'status' => 'open']);

        // 3 tin open của 3 hộ chưa xác minh tại area1.
        $this->insertListing($unsubmittedFarm->id, $catalog, ['area_id' => $catalog['area1'], 'available_quantity_kg' => '5.000', 'status' => 'open']);
        $this->insertListing($pendingFarm->id, $catalog, ['area_id' => $catalog['area1'], 'available_quantity_kg' => '6.000', 'status' => 'open']);
        $this->insertListing($rejectedFarm->id, $catalog, ['area_id' => $catalog['area1'], 'available_quantity_kg' => '7.000', 'status' => 'open']);

        $response = $this->getJson(self::MAP_AREAS_ENDPOINT)->assertOk();

        /** @var list<array<string, mixed>> $areas */
        $areas = $response->json('data');
        $byCode = $this->indexByCode($areas);

        // area1: 3 + 1 + 3 = 7 tin open; tổng sản lượng = 10+20+30+15+5+6+7 = 93.000; verified_farms_count = 2.
        $this->assertSame(7, $byCode['PHUONG_XUAN_DAI']['open_listings_count']);
        $this->assertSame('93.000', $byCode['PHUONG_XUAN_DAI']['total_available_quantity_kg']);
        $this->assertSame(2, $byCode['PHUONG_XUAN_DAI']['verified_farms_count']);

        // area2: 1 tin open từ verifiedFarm1; tổng = 40.000; verified_farms_count = 1.
        $this->assertSame(1, $byCode['PHUONG_SONG_CAU']['open_listings_count']);
        $this->assertSame('40.000', $byCode['PHUONG_SONG_CAU']['total_available_quantity_kg']);
        $this->assertSame(1, $byCode['PHUONG_SONG_CAU']['verified_farms_count']);

        $this->assertSame(8, $response->json('meta.total_open_listings'));
    }

    /**
     * Yêu cầu 18–20 (BR24, NFR15): Giữ latitude/longitude = null khi DB null kể cả khi có bè
     * chứa tọa độ chính xác; tuyệt đối không lộ tọa độ bè, danh sách hộ nuôi, thông tin cá nhân
     * hay tài liệu xác minh; hỗ trợ trả tọa độ khu vực trong tương lai nếu bảng areas có giá trị.
     */
    public function test_map_areas_keeps_null_coordinates_and_never_exposes_raft_coordinates_or_private_data(): void
    {
        $catalog = $this->seedCatalog();
        $admin = $this->createUserWithRole('map-privacy-admin@example.test', RoleCode::Admin);
        [, $farm] = $this->createFarmerWithFarm('map-privacy-farm@example.test', $catalog['area1'], [
            'name' => 'Hộ Nuôi Tuyệt Mật Bản Đồ',
            'representative_name' => 'Lê Văn Đại Diện Bí Mật',
            'phone' => '0918777666',
            'address' => 'Số 123 Đường Riêng Tư, Sông Cầu',
        ]);

        $raft = $this->createRaft($farm, $catalog['area1'], 'BE-MAP-SECRET-01', 13.4567891, 109.2234567);

        $verificationRequestId = (int) DB::table('verification_requests')->insertGetId([
            'farm_id' => $farm->id,
            'status' => 'approved',
            'submitted_at' => now()->subDays(2),
            'reviewed_by' => $admin->id,
            'reviewed_at' => now()->subDay(),
            'review_note' => 'Ghi chú nội bộ duyệt hộ nuôi bản đồ',
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDay(),
        ]);

        DB::table('verification_documents')->insert([
            'request_id' => $verificationRequestId,
            'doc_type' => 'license',
            'original_name' => 'giay-phep-bi-mat.pdf',
            'storage_disk' => 'private',
            'storage_path' => 'verification/'.$farm->id.'/secret-license.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 54321,
            'created_at' => now()->subDays(2),
        ]);

        $this->insertListing($farm->id, $catalog, [
            'raft_id' => $raft->id,
            'area_id' => $catalog['area1'],
            'status' => 'open',
        ]);

        // Kiểm tra thêm khả năng mở rộng tương lai: nếu một khu vực được nạp tọa độ tâm xác thực ở bảng areas,
        // API trả đúng tọa độ của khu vực đó (area2), trong khi area1 vẫn giữ null dù có bè mang tọa độ!
        DB::table('areas')->where('id', $catalog['area2'])->update([
            'latitude' => 13.4555000,
            'longitude' => 109.2222000,
        ]);

        $response = $this->getJson(self::MAP_AREAS_ENDPOINT)->assertOk();
        $payload = $response->json();
        $rawContent = (string) $response->getContent();

        /** @var list<array<string, mixed>> $areas */
        $areas = $payload['data'];
        $byCode = $this->indexByCode($areas);

        // area1 có bè mang tọa độ nhưng bảng areas đang NULL -> API PHẢI giữ null.
        $this->assertNull($byCode['PHUONG_XUAN_DAI']['latitude']);
        $this->assertNull($byCode['PHUONG_XUAN_DAI']['longitude']);

        // area2 có tọa độ tâm cấp khu vực trong bảng areas -> API trả đúng tọa độ đó.
        $this->assertEqualsWithDelta(13.4555, (float) $byCode['PHUONG_SONG_CAU']['latitude'], 0.000001);
        $this->assertEqualsWithDelta(109.2222, (float) $byCode['PHUONG_SONG_CAU']['longitude'], 0.000001);

        $forbiddenKeys = [
            'rafts',
            'raft',
            'raft_id',
            'location_visibility',
            'farms',
            'farm',
            'farm_id',
            'phone',
            'address',
            'representative_name',
            'owner_user_id',
            'is_owner',
            'verification_requests',
            'verification_documents',
            'storage_path',
            'storage_disk',
            'is_active',
            'deleted_at',
        ];
        $this->assertNoForbiddenKeysRecursively($payload, $forbiddenKeys);

        foreach ([
            '13.4567891',
            '109.2234567',
            'BE-MAP-SECRET-01',
            'Hộ Nuôi Tuyệt Mật Bản Đồ',
            'Lê Văn Đại Diện Bí Mật',
            '0918777666',
            'Số 123 Đường Riêng Tư',
            'secret-license.pdf',
            'Ghi chú nội bộ duyệt hộ nuôi bản đồ',
        ] as $secretValue) {
            $this->assertStringNotContainsString($secretValue, $rawContent);
        }
    }

    /**
     * S3-03 không hỗ trợ query filter (species_id, size_grade_id): bỏ qua query lạ và vẫn trả tổng hợp toàn khu vực.
     */
    public function test_map_areas_ignores_unsupported_query_parameters_and_returns_full_area_aggregation(): void
    {
        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('map-no-filter@example.test', $catalog['area1']);

        $this->insertListing($farm->id, $catalog, [
            'area_id' => $catalog['area1'],
            'species_id' => $catalog['species1'],
            'size_grade_id' => $catalog['grade1'],
            'status' => 'open',
        ]);
        $this->insertListing($farm->id, $catalog, [
            'area_id' => $catalog['area1'],
            'species_id' => $catalog['species2'],
            'size_grade_id' => $catalog['grade2'],
            'status' => 'open',
        ]);

        $plainPayload = $this->getJson(self::MAP_AREAS_ENDPOINT)->assertOk()->json();
        $filteredPayload = $this->getJson(
            self::MAP_AREAS_ENDPOINT.'?species_id='.$catalog['species1'].'&size_grade_id='.$catalog['grade1']
        )->assertOk()->json();

        $this->assertSame($plainPayload, $filteredPayload);
        $this->assertSame(2, $filteredPayload['meta']['total_open_listings']);
    }

    /**
     * Yêu cầu 23: Chống N+1 tuyệt đối — bật Model::preventLazyLoading(true) và kiểm chứng số query SQL
     * luôn cố định <= 2 bất kể số lượng tin đăng và hộ nuôi tăng lên trên nhiều khu vực.
     */
    public function test_map_areas_prevents_n_plus_one_and_executes_at_most_two_queries(): void
    {
        $catalog = $this->seedCatalog();
        [, $farm1] = $this->createFarmerWithFarm('map-nplus1-1@example.test', $catalog['area1']);

        $this->insertListing($farm1->id, $catalog, ['area_id' => $catalog['area1'], 'status' => 'open']);

        Model::preventLazyLoading(true);
        try {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::MAP_AREAS_ENDPOINT)->assertOk();
            $queriesSmall = count(DB::getQueryLog());
            DB::disableQueryLog();

            // Tạo thêm nhiều hộ nuôi và 15 tin open trải khắp cả 5 khu vực.
            $allAreaIds = Area::query()->orderBy('sort_order')->pluck('id')->all();
            for ($f = 2; $f <= 6; $f++) {
                [, $extraFarm] = $this->createFarmerWithFarm(
                    'map-nplus1-'.$f.'@example.test',
                    (int) $allAreaIds[($f - 1) % count($allAreaIds)]
                );
                for ($l = 0; $l < 3; $l++) {
                    $this->insertListing($extraFarm->id, $catalog, [
                        'area_id' => (int) $allAreaIds[($f + $l) % count($allAreaIds)],
                        'status' => 'open',
                    ]);
                }
            }

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::MAP_AREAS_ENDPOINT)->assertOk();
            $queriesLarge = count(DB::getQueryLog());
            DB::disableQueryLog();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertSame($queriesSmall, $queriesLarge);
        $this->assertLessThanOrEqual(2, $queriesLarge);
    }

    /**
     * @param  list<array<string, mixed>>  $areas
     * @return array<string, array<string, mixed>>
     */
    private function indexByCode(array $areas): array
    {
        $indexed = [];
        foreach ($areas as $area) {
            $indexed[(string) $area['code']] = $area;
        }

        return $indexed;
    }

    /**
     * @param  array<mixed>  $payload
     * @param  list<string>  $forbiddenKeys
     */
    private function assertNoForbiddenKeysRecursively(array $payload, array $forbiddenKeys, string $path = 'root'): void
    {
        foreach ($payload as $key => $value) {
            $currentPath = $path.'.'.(string) $key;

            if (is_string($key)) {
                $this->assertNotContains(
                    $key,
                    $forbiddenKeys,
                    sprintf('Trường bị cấm "%s" không được phép xuất hiện tại "%s".', $key, $currentPath)
                );
            }

            if (is_array($value)) {
                $this->assertNoForbiddenKeysRecursively($value, $forbiddenKeys, $currentPath);
            }
        }
    }

    /**
     * @return array{area1: int, area2: int, species1: int, species2: int, grade1: int, grade2: int}
     */
    private function seedCatalog(): array
    {
        $this->seed(CatalogSeeder::class);

        $areas = Area::query()->orderBy('sort_order')->pluck('id')->all();
        $species = LobsterSpecies::query()->orderBy('sort_order')->pluck('id')->all();
        $grades = SizeGrade::query()->orderBy('sort_order')->pluck('id')->all();

        return [
            'area1' => (int) $areas[0],
            'area2' => (int) $areas[1],
            'species1' => (int) $species[0],
            'species2' => (int) $species[1],
            'grade1' => (int) $grades[0],
            'grade2' => (int) $grades[1],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  array{area1: int, area2: int, species1: int, species2: int, grade1: int, grade2: int}  $catalog
     */
    private function insertListing(int $farmId, array $catalog, array $overrides = []): int
    {
        $now = now();

        return (int) DB::table('supply_listings')->insertGetId(array_merge([
            'farm_id' => $farmId,
            'raft_id' => null,
            'species_id' => $catalog['species1'],
            'size_grade_id' => $catalog['grade1'],
            'area_id' => $catalog['area1'],
            'title' => 'Tôm hùm Sông Cầu tươi sống',
            'description' => 'Mô tả nguồn cung tiêu chuẩn.',
            'reference_price' => 1400000,
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '50.000',
            'expected_harvest_date' => '2026-12-28',
            'status' => 'open',
            'rejected_reason' => null,
            'published_at' => $now,
            'closed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ], $overrides));
    }

    private function createRaft(
        Farm $farm,
        int $areaId,
        string $code,
        ?float $lat = null,
        ?float $lng = null,
    ): Raft {
        $raft = new Raft([
            'code' => $code,
            'name' => 'Bè '.$code,
            'area_id' => $areaId,
            'latitude' => $lat,
            'longitude' => $lng,
            'note' => 'Ghi chú riêng tư của hộ',
        ]);
        $raft->farm_id = $farm->id;
        $raft->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft->status = RaftStatus::Active;
        $raft->save();

        return $raft;
    }

    private function createUserWithRole(string $email, RoleCode $roleCode): User
    {
        $user = new User([
            'full_name' => 'User '.$roleCode->value,
            'email' => $email,
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()->where('code', $roleCode->value)->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $farmOverrides
     * @return array{0: User, 1: Farm}
     */
    private function createFarmerWithFarm(
        string $email,
        int $areaId,
        array $farmOverrides = [],
        FarmVerificationStatus $verificationStatus = FarmVerificationStatus::Verified,
    ): array {
        $farmer = $this->createUserWithRole($email, RoleCode::Farmer);

        $farm = new Farm(array_merge([
            'name' => 'Hộ nuôi '.$email,
            'representative_name' => 'Nguyễn Văn Đại Diện',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
            'description' => 'Mô tả công khai của hộ nuôi.',
        ], $farmOverrides));
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = $verificationStatus;
        $farm->verified_at = $verificationStatus === FarmVerificationStatus::Verified ? now() : null;
        $farm->save();

        return [$farmer, $farm];
    }
}
