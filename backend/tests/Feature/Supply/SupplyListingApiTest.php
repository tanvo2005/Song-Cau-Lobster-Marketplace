<?php

declare(strict_types=1);

namespace Tests\Feature\Supply;

use App\Enums\AuditAction;
use App\Enums\FarmVerificationStatus;
use App\Enums\RaftLocationVisibility;
use App\Enums\RaftStatus;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Farm;
use App\Models\LobsterSpecies;
use App\Models\Raft;
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class SupplyListingApiTest extends TestCase
{
    use RefreshDatabase;

    private const LISTINGS_ENDPOINT = '/api/v1/farmer/supply-listings';

    public function test_farmer_without_farm_receives_409_on_list_and_create(): void
    {
        $catalog = $this->seedCatalog();
        $farmer = $this->createUser(RoleCode::Farmer, 'supply-no-farm@example.test');
        $token = $this->issueToken($farmer);

        $this->withToken($token)
            ->getJson(self::LISTINGS_ENDPOINT)
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->withToken($token)
            ->postJson(self::LISTINGS_ENDPOINT, $this->validPayload($catalog))
            ->assertConflict()
            ->assertJsonStructure(['message']);
    }

    /**
     * US08, FR13, FR16, BR08, AC06, AC07, ADR-0004:
     * Hộ chưa xác minh vẫn tạo tin; area_id suy từ bè; khối lượng trả chuỗi 3 chữ số lẻ; giá tham khảo int; ngày quá khứ hợp lệ; không lộ tọa độ bè.
     */
    public function test_unverified_farmer_can_create_listing_with_raft_derives_area_formats_decimals_and_hides_raft_coords(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-create@example.test', $catalog['area1']);
        $raft = $this->createRaft($farm, $catalog['area2'], 'BE-01', RaftStatus::Active, 13.4512345, 109.2234567);
        $token = $this->issueToken($farmer);

        $response = $this->withToken($token)->postJson(self::LISTINGS_ENDPOINT, [
            'raft_id' => $raft->id,
            'species_id' => $catalog['species1'],
            'size_grade_id' => $catalog['size1'],
            'title' => '  Tôm hùm xanh loại 1 tại bè Xuân Cảnh  ',
            'description' => '  Nguồn cung ổn định cho thương lái  ',
            'reference_price' => 1450000,
            'expected_quantity_kg' => '150.5',
            'available_quantity_kg' => '120.125',
            'expected_harvest_date' => '2025-01-15',
            // Các trường bị khóa phải bị bỏ qua
            'area_id' => $catalog['area1'],
            'status' => 'open',
            'farm_id' => 999999,
            'rejected_reason' => 'Fake reason',
            'published_at' => '2026-01-01 00:00:00',
            'closed_at' => '2026-01-01 00:00:00',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'farm_id',
                    'raft_id',
                    'species_id',
                    'size_grade_id',
                    'area_id',
                    'title',
                    'description',
                    'reference_price',
                    'expected_quantity_kg',
                    'available_quantity_kg',
                    'expected_harvest_date',
                    'status',
                    'rejected_reason',
                    'published_at',
                    'closed_at',
                    'area' => ['id', 'code', 'name', 'level'],
                    'species' => ['id', 'code', 'name'],
                    'size_grade' => ['id', 'code', 'name', 'min_weight_g', 'max_weight_g'],
                    'raft' => ['id', 'code', 'name', 'area_id', 'area', 'status'],
                    'created_at',
                    'updated_at',
                ],
                'message',
            ])
            ->assertJsonPath('data.farm_id', $farm->id)
            ->assertJsonPath('data.raft_id', $raft->id)
            ->assertJsonPath('data.area_id', $catalog['area2'])
            ->assertJsonPath('data.title', 'Tôm hùm xanh loại 1 tại bè Xuân Cảnh')
            ->assertJsonPath('data.description', 'Nguồn cung ổn định cho thương lái')
            ->assertJsonPath('data.expected_harvest_date', '2025-01-15')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.rejected_reason', null)
            ->assertJsonPath('data.published_at', null)
            ->assertJsonPath('data.closed_at', null)
            ->assertJsonMissingPath('data.deleted_at')
            ->assertJsonMissingPath('data.raft.latitude')
            ->assertJsonMissingPath('data.raft.longitude')
            ->assertJsonMissingPath('data.raft.location_visibility')
            ->assertJsonMissingPath('data.raft.note');

        $data = $response->json('data');
        $this->assertSame('150.500', $data['expected_quantity_kg']);
        $this->assertSame('120.125', $data['available_quantity_kg']);
        $this->assertSame(1450000, $data['reference_price']);
    }

    public function test_farmer_can_create_farm_level_listing_without_raft_deriving_area_from_farm(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-farm-level@example.test', $catalog['area1']);
        $token = $this->issueToken($farmer);

        $response = $this->withToken($token)->postJson(self::LISTINGS_ENDPOINT, [
            'raft_id' => null,
            'species_id' => $catalog['species1'],
            'size_grade_id' => $catalog['size1'],
            'title' => 'Tôm hùm bông cấp hộ nuôi',
            'description' => '   ',
            'reference_price' => null,
            'expected_quantity_kg' => '80',
            'available_quantity_kg' => '0',
            'expected_harvest_date' => null,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.farm_id', $farm->id)
            ->assertJsonPath('data.raft_id', null)
            ->assertJsonPath('data.raft', null)
            ->assertJsonPath('data.area_id', $catalog['area1'])
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.reference_price', null)
            ->assertJsonPath('data.expected_harvest_date', null);

        $this->assertSame('80.000', $response->json('data.expected_quantity_kg'));
        $this->assertSame('0.000', $response->json('data.available_quantity_kg'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidStorePayloadProvider')]
    public function test_store_rejects_invalid_payloads_with_422_without_accept_header(
        array $overrides,
        string $errorField,
    ): void {
        $catalog = $this->seedCatalog();
        [$farmer] = $this->createFarmerWithFarm('supply-invalid@example.test', $catalog['area1']);
        $token = $this->issueToken($farmer);

        $payload = array_merge($this->validPayload($catalog), $overrides);

        $this->withToken($token)
            ->post(self::LISTINGS_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$errorField]]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidStorePayloadProvider(): array
    {
        return [
            'title too short' => [['title' => 'Tôm'], 'title'],
            'title too long' => [['title' => str_repeat('a', 201)], 'title'],
            'description too long' => [['description' => str_repeat('b', 5001)], 'description'],
            'zero expected_quantity_kg' => [['expected_quantity_kg' => '0'], 'expected_quantity_kg'],
            'negative expected_quantity_kg' => [['expected_quantity_kg' => '-5'], 'expected_quantity_kg'],
            'negative available_quantity_kg' => [['available_quantity_kg' => '-0.001'], 'available_quantity_kg'],
            'available exceeds expected by 0.001' => [
                ['expected_quantity_kg' => '100.000', 'available_quantity_kg' => '100.001'],
                'available_quantity_kg',
            ],
            'more than 3 decimal places' => [['expected_quantity_kg' => '10.1234'], 'expected_quantity_kg'],
            'negative reference_price' => [['reference_price' => -1], 'reference_price'],
            'decimal reference_price' => [['reference_price' => 125000.5], 'reference_price'],
            'invalid harvest date format' => [['expected_harvest_date' => '20/12/2026'], 'expected_harvest_date'],
            'invalid calendar date' => [['expected_harvest_date' => '2026-02-30'], 'expected_harvest_date'],
            'non-existent species_id' => [['species_id' => 9999], 'species_id'],
            'non-existent size_grade_id' => [['size_grade_id' => 9999], 'size_grade_id'],
        ];
    }

    public function test_store_and_patch_reject_inactive_catalog_inactive_raft_and_other_farms_raft_with_422(): void
    {
        $catalog = $this->seedCatalog();
        [$farmerA, $farmA] = $this->createFarmerWithFarm('supply-refs-a@example.test', $catalog['area1']);
        [, $farmB] = $this->createFarmerWithFarm('supply-refs-b@example.test', $catalog['area1']);
        $tokenA = $this->issueToken($farmerA);

        $inactiveRaftA = $this->createRaft($farmA, $catalog['area1'], 'BE-INACTIVE', RaftStatus::Inactive);
        $activeRaftB = $this->createRaft($farmB, $catalog['area1'], 'BE-OTHER', RaftStatus::Active);

        $inactiveSpeciesId = (int) DB::table('lobster_species')->insertGetId([
            'code' => 'INACTIVE_SP', 'name' => 'Loài ẩn', 'sort_order' => 99, 'is_active' => 0,
        ]);
        $inactiveSizeId = (int) DB::table('size_grades')->insertGetId([
            'code' => 'INACTIVE_SZ', 'name' => 'Size ẩn', 'min_weight_g' => 1, 'max_weight_g' => 10, 'sort_order' => 99, 'is_active' => 0,
        ]);

        // POST rejections
        $this->withToken($tokenA)
            ->post(self::LISTINGS_ENDPOINT, array_merge($this->validPayload($catalog), ['raft_id' => $inactiveRaftA->id]))
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors' => ['raft_id']]);

        $this->withToken($tokenA)
            ->post(self::LISTINGS_ENDPOINT, array_merge($this->validPayload($catalog), ['raft_id' => $activeRaftB->id]))
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors' => ['raft_id']]);

        $this->withToken($tokenA)
            ->post(self::LISTINGS_ENDPOINT, array_merge($this->validPayload($catalog), ['species_id' => $inactiveSpeciesId]))
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors' => ['species_id']]);

        $this->withToken($tokenA)
            ->post(self::LISTINGS_ENDPOINT, array_merge($this->validPayload($catalog), ['size_grade_id' => $inactiveSizeId]))
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors' => ['size_grade_id']]);

        // PATCH rejections
        $listingId = $this->insertListing($farmA->id, $catalog, ['status' => 'draft']);

        $this->withToken($tokenA)
            ->patch(self::LISTINGS_ENDPOINT.'/'.$listingId, ['raft_id' => $inactiveRaftA->id])
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors' => ['raft_id']]);

        $this->withToken($tokenA)
            ->patch(self::LISTINGS_ENDPOINT.'/'.$listingId, ['raft_id' => $activeRaftB->id])
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors' => ['raft_id']]);
    }

    public function test_list_returns_only_own_listings_ordered_newest_first_with_filters_pagination_and_no_n_plus_one(): void
    {
        $catalog = $this->seedCatalog();
        [$farmerA, $farmA] = $this->createFarmerWithFarm('supply-list-a@example.test', $catalog['area1']);
        [, $farmB] = $this->createFarmerWithFarm('supply-list-b@example.test', $catalog['area1']);
        $raftA = $this->createRaft($farmA, $catalog['area1'], 'BE-L1');
        $tokenA = $this->issueToken($farmerA);

        $l1 = $this->insertListing($farmA->id, $catalog, ['status' => 'draft', 'species_id' => $catalog['species1'], 'raft_id' => $raftA->id, 'created_at' => now()->subHours(4)]);
        $l2 = $this->insertListing($farmA->id, $catalog, ['status' => 'open', 'species_id' => $catalog['species2'], 'raft_id' => $raftA->id, 'created_at' => now()->subHours(3)]);
        $l3 = $this->insertListing($farmA->id, $catalog, ['status' => 'open', 'species_id' => $catalog['species1'], 'raft_id' => null, 'created_at' => now()->subHours(2)]);
        $l4 = $this->insertListing($farmA->id, $catalog, ['status' => 'closed', 'species_id' => $catalog['species1'], 'raft_id' => null, 'created_at' => now()->subHour()]);
        $this->insertListing($farmB->id, $catalog, ['status' => 'open', 'created_at' => now()]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $all = $this->withToken($tokenA)
            ->getJson(self::LISTINGS_ENDPOINT)
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.per_page', 20);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([$l4, $l3, $l2, $l1], array_column($all->json('data'), 'id'));

        foreach (['from `lobster_species`', 'from `size_grades`', 'from `rafts`'] as $needle) {
            $count = count(array_filter($queries, static fn (array $q): bool => str_contains(strtolower($q['query']), $needle)));
            $this->assertLessThanOrEqual(1, $count, sprintf('N+1 detected for [%s]', $needle));
        }

        $openOnly = $this->withToken($tokenA)
            ->getJson(self::LISTINGS_ENDPOINT.'?status=open')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
        $this->assertSame([$l3, $l2], array_column($openOnly->json('data'), 'id'));

        $speciesTwo = $this->withToken($tokenA)
            ->getJson(self::LISTINGS_ENDPOINT.'?species_id='.$catalog['species2'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->assertSame([$l2], array_column($speciesTwo->json('data'), 'id'));

        $pageTwo = $this->withToken($tokenA)
            ->getJson(self::LISTINGS_ENDPOINT.'?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2);
        $this->assertSame([$l2, $l1], array_column($pageTwo->json('data'), 'id'));
    }

    #[DataProvider('invalidListQueryProvider')]
    public function test_list_rejects_invalid_query_parameters_with_422_without_accept_header(
        string $query,
        string $errorField,
    ): void {
        $catalog = $this->seedCatalog();
        [$farmer] = $this->createFarmerWithFarm('supply-bad-list@example.test', $catalog['area1']);
        $token = $this->issueToken($farmer);

        $this->withToken($token)
            ->get(self::LISTINGS_ENDPOINT.'?'.$query)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$errorField]]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidListQueryProvider(): array
    {
        return [
            'invalid status' => ['status=published', 'status'],
            'non-positive species_id' => ['species_id=0', 'species_id'],
            'per_page below min' => ['per_page=0', 'per_page'],
            'per_page above max' => ['per_page=101', 'per_page'],
            'page below min' => ['page=0', 'page'],
        ];
    }

    public function test_show_returns_own_listing_and_missing_id_returns_clean_404(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-show@example.test', $catalog['area1']);
        $token = $this->issueToken($farmer);
        $listingId = $this->insertListing($farm->id, $catalog);

        $this->withToken($token)
            ->getJson(self::LISTINGS_ENDPOINT.'/'.$listingId)
            ->assertOk()
            ->assertJsonPath('data.id', $listingId);

        $notFound = $this->withToken($token)
            ->get(self::LISTINGS_ENDPOINT.'/999999')
            ->assertNotFound()
            ->assertJsonStructure(['message']);

        $msg = (string) $notFound->json('message');
        $this->assertStringNotContainsString('The route', $msg);
        $this->assertStringNotContainsString('App\\Models', $msg);
    }

    public function test_patch_on_draft_and_rejected_resyncs_area_when_switching_or_clearing_raft(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-patch-raft@example.test', $catalog['area1']);
        $raftInArea2 = $this->createRaft($farm, $catalog['area2'], 'BE-A2');
        $token = $this->issueToken($farmer);

        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'rejected', 'raft_id' => null, 'area_id' => $catalog['area1']]);

        // Gắn bè ở area2 -> area_id tự chuyển sang area2
        $this->withToken($token)
            ->patchJson(self::LISTINGS_ENDPOINT.'/'.$listingId, ['raft_id' => $raftInArea2->id])
            ->assertOk()
            ->assertJsonPath('data.raft_id', $raftInArea2->id)
            ->assertJsonPath('data.area_id', $catalog['area2'])
            ->assertJsonPath('data.status', 'rejected');

        // Bỏ gắn bè (raft_id = null) -> area_id tự quay về farm.area_id (area1)
        $this->withToken($token)
            ->patchJson(self::LISTINGS_ENDPOINT.'/'.$listingId, ['raft_id' => null])
            ->assertOk()
            ->assertJsonPath('data.raft_id', null)
            ->assertJsonPath('data.area_id', $catalog['area1'])
            ->assertJsonPath('data.status', 'rejected');
    }

    /**
     * ADR-0004 (S2-Q3, S2-Q4): Tin open/sold_out sửa số lượng/ngày hoặc gửi lại giá trị lõi y hệt thì giữ trạng thái;
     * open có available_quantity_kg = 0 tự chuyển sold_out; sửa trường lõi thực sự thay đổi chuyển pending_review.
     */
    public function test_patch_on_open_and_sold_out_enforces_core_field_moderation_and_auto_sold_out(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-patch-open@example.test', $catalog['area1']);
        $token = $this->issueToken($farmer);

        $openId = $this->insertListing($farm->id, $catalog, [
            'status' => 'open',
            'title' => 'Tiêu đề đã duyệt',
            'reference_price' => '1300000',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);

        // 1. Sửa ngày thu hoạch + gửi lại đúng tiêu đề cũ (không thay đổi thực sự) -> giữ open
        $this->withToken($token)
            ->patchJson(self::LISTINGS_ENDPOINT.'/'.$openId, [
                'title' => 'Tiêu đề đã duyệt',
                'expected_harvest_date' => '2026-12-28',
                'available_quantity_kg' => '60.25',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.available_quantity_kg', '60.250');

        // 2. Đưa available_quantity_kg về 0 trên tin open -> tự chuyển sold_out
        $this->withToken($token)
            ->patchJson(self::LISTINGS_ENDPOINT.'/'.$openId, [
                'available_quantity_kg' => '0',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'sold_out')
            ->assertJsonPath('data.available_quantity_kg', '0.000');

        // 3. Sửa giá tham khảo thực sự đổi trên tin sold_out -> chuyển pending_review
        $this->withToken($token)
            ->patchJson(self::LISTINGS_ENDPOINT.'/'.$openId, [
                'reference_price' => 1500000,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_review')
            ->assertJsonPath('data.reference_price', 1500000);

        // 4. Sửa tiêu đề thực sự đổi trên tin open -> chuyển pending_review
        $openId2 = $this->insertListing($farm->id, $catalog, ['status' => 'open', 'title' => 'Tiêu đề gốc']);
        $this->withToken($token)
            ->patchJson(self::LISTINGS_ENDPOINT.'/'.$openId2, ['title' => 'Tiêu đề thay đổi'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_review');
    }

    #[DataProvider('nonEditableStatusProvider')]
    public function test_patch_returns_409_for_non_editable_statuses(string $status): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-409-'.$status.'@example.test', $catalog['area1']);
        $token = $this->issueToken($farmer);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => $status]);

        $this->withToken($token)
            ->patchJson(self::LISTINGS_ENDPOINT.'/'.$listingId, ['title' => 'Cố tình sửa'])
            ->assertConflict()
            ->assertJsonStructure(['message']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonEditableStatusProvider(): array
    {
        return [
            'pending_review' => ['pending_review'],
            'closed' => ['closed'],
            'hidden' => ['hidden'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('emptyOrLockedPatchProvider')]
    public function test_patch_rejects_empty_body_or_locked_fields_only_with_422(array $payload): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-locked-patch@example.test', $catalog['area1']);
        $token = $this->issueToken($farmer);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'draft']);

        $this->withToken($token)
            ->patch(self::LISTINGS_ENDPOINT.'/'.$listingId, $payload)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function emptyOrLockedPatchProvider(): array
    {
        return [
            'empty body' => [[]],
            'only status' => [['status' => 'open']],
            'only locked fields' => [['area_id' => 1, 'farm_id' => 1, 'published_at' => '2026-01-01', 'closed_at' => '2026-01-01']],
        ];
    }

    public function test_quantity_endpoint_enforces_bcmath_bounds_auto_sold_out_and_allowed_statuses(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-qty@example.test', $catalog['area1']);
        $token = $this->issueToken($farmer);

        $openId = $this->insertListing($farm->id, $catalog, [
            'status' => 'open',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);

        // Vượt expected 0.001 -> 422
        $this->withToken($token)
            ->patch(self::LISTINGS_ENDPOINT.'/'.$openId.'/quantity', ['available_quantity_kg' => '100.001'])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['available_quantity_kg']]);

        // Cập nhật hợp lệ cả 2 trường
        $this->withToken($token)
            ->patchJson(self::LISTINGS_ENDPOINT.'/'.$openId.'/quantity', [
                'expected_quantity_kg' => '120.5',
                'available_quantity_kg' => '50.125',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.expected_quantity_kg', '120.500')
            ->assertJsonPath('data.available_quantity_kg', '50.125');

        // Cập nhật available = 0 trên open -> tự chuyển sold_out
        $this->withToken($token)
            ->patchJson(self::LISTINGS_ENDPOINT.'/'.$openId.'/quantity', ['available_quantity_kg' => '0'])
            ->assertOk()
            ->assertJsonPath('data.status', 'sold_out')
            ->assertJsonPath('data.available_quantity_kg', '0.000');

        // Trạng thái cấm cập nhật nhanh số lượng -> 409
        foreach (['pending_review', 'closed', 'hidden', 'rejected'] as $blockedStatus) {
            $blockedId = $this->insertListing($farm->id, $catalog, ['status' => $blockedStatus]);
            $this->withToken($token)
                ->patchJson(self::LISTINGS_ENDPOINT.'/'.$blockedId.'/quantity', ['available_quantity_kg' => '10'])
                ->assertConflict();
        }
    }

    public function test_submit_mark_sold_out_reopen_close_and_delete_follow_state_machine(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-fsm@example.test', $catalog['area1']);
        $token = $this->issueToken($farmer);

        // 1. submit: draft với available = 0 -> 422
        $zeroDraft = $this->insertListing($farm->id, $catalog, ['status' => 'draft', 'available_quantity_kg' => '0.000']);
        $this->withToken($token)
            ->post(self::LISTINGS_ENDPOINT.'/'.$zeroDraft.'/submit')
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['available_quantity_kg']]);

        // 2. submit: draft & rejected -> pending_review (xóa rejected_reason)
        $draftId = $this->insertListing($farm->id, $catalog, ['status' => 'draft', 'available_quantity_kg' => '30.000']);
        $this->withToken($token)
            ->postJson(self::LISTINGS_ENDPOINT.'/'.$draftId.'/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_review');

        $rejectedId = $this->insertListing($farm->id, $catalog, [
            'status' => 'rejected',
            'rejected_reason' => 'Thiếu mô tả nguồn gốc',
            'available_quantity_kg' => '30.000',
        ]);
        $this->withToken($token)
            ->postJson(self::LISTINGS_ENDPOINT.'/'.$rejectedId.'/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_review')
            ->assertJsonPath('data.rejected_reason', null);

        // submit khi đã open -> 409
        $openId = $this->insertListing($farm->id, $catalog, ['status' => 'open', 'expected_quantity_kg' => '100.000', 'available_quantity_kg' => '40.000']);
        $this->withToken($token)->postJson(self::LISTINGS_ENDPOINT.'/'.$openId.'/submit')->assertConflict();

        // 3. mark-sold-out: open -> sold_out, lặp lại -> 409
        $this->withToken($token)
            ->postJson(self::LISTINGS_ENDPOINT.'/'.$openId.'/mark-sold-out')
            ->assertOk()
            ->assertJsonPath('data.status', 'sold_out');
        $this->withToken($token)
            ->postJson(self::LISTINGS_ENDPOINT.'/'.$openId.'/mark-sold-out')
            ->assertConflict();

        // 4. reopen: sold_out với available = 0 -> 422; truyền available > 0 hợp lệ -> open
        DB::table('supply_listings')->where('id', $openId)->update(['available_quantity_kg' => '0.000']);
        $this->withToken($token)
            ->post(self::LISTINGS_ENDPOINT.'/'.$openId.'/reopen')
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['available_quantity_kg']]);

        $this->withToken($token)
            ->post(self::LISTINGS_ENDPOINT.'/'.$openId.'/reopen', ['available_quantity_kg' => '100.001'])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['available_quantity_kg']]);

        $this->withToken($token)
            ->postJson(self::LISTINGS_ENDPOINT.'/'.$openId.'/reopen', ['available_quantity_kg' => '25.25'])
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.available_quantity_kg', '25.250');

        // 5. close: draft/rejected/open/sold_out/hidden -> closed; pending_review & closed -> 409
        foreach (['draft', 'rejected', 'open', 'sold_out', 'hidden'] as $closable) {
            $id = $this->insertListing($farm->id, $catalog, ['status' => $closable]);
            $res = $this->withToken($token)
                ->postJson(self::LISTINGS_ENDPOINT.'/'.$id.'/close')
                ->assertOk()
                ->assertJsonPath('data.status', 'closed');
            $this->assertNotNull($res->json('data.closed_at'));
            $this->withToken($token)->postJson(self::LISTINGS_ENDPOINT.'/'.$id.'/close')->assertConflict();
        }

        $pendingId = $this->insertListing($farm->id, $catalog, ['status' => 'pending_review']);
        $this->withToken($token)->postJson(self::LISTINGS_ENDPOINT.'/'.$pendingId.'/close')->assertConflict();

        // 6. DELETE: chỉ xóa mềm khi draft -> 204; trạng thái khác -> 409
        $deletableDraft = $this->insertListing($farm->id, $catalog, ['status' => 'draft']);
        $this->withToken($token)->deleteJson(self::LISTINGS_ENDPOINT.'/'.$deletableDraft)->assertNoContent();
        $this->assertNotNull(DB::table('supply_listings')->where('id', $deletableDraft)->value('deleted_at'));
        $this->withToken($token)->getJson(self::LISTINGS_ENDPOINT.'/'.$deletableDraft)->assertNotFound();

        foreach (['pending_review', 'open', 'sold_out', 'closed', 'rejected', 'hidden'] as $nonDeletable) {
            $id = $this->insertListing($farm->id, $catalog, ['status' => $nonDeletable]);
            $this->withToken($token)->deleteJson(self::LISTINGS_ENDPOINT.'/'.$id)->assertConflict();
            $this->assertNull(DB::table('supply_listings')->where('id', $id)->value('deleted_at'));
        }
    }

    /**
     * ADR-0004 (S2-Q2): Đổi raft.area_id đồng bộ các tin gắn bè chưa closed & chưa soft-delete; giữ nguyên closed & soft-delete.
     */
    public function test_updating_raft_area_syncs_only_non_closed_non_deleted_raft_listings(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-sync-raft@example.test', $catalog['area1']);
        $raft = $this->createRaft($farm, $catalog['area1'], 'BE-SYNC');
        $token = $this->issueToken($farmer);

        $openId = $this->insertListing($farm->id, $catalog, ['raft_id' => $raft->id, 'area_id' => $catalog['area1'], 'status' => 'open']);
        $draftId = $this->insertListing($farm->id, $catalog, ['raft_id' => $raft->id, 'area_id' => $catalog['area1'], 'status' => 'draft']);
        $closedId = $this->insertListing($farm->id, $catalog, ['raft_id' => $raft->id, 'area_id' => $catalog['area1'], 'status' => 'closed']);
        $deletedId = $this->insertListing($farm->id, $catalog, ['raft_id' => $raft->id, 'area_id' => $catalog['area1'], 'status' => 'draft', 'deleted_at' => now()]);

        $this->withToken($token)
            ->patchJson('/api/v1/farmer/rafts/'.$raft->id, ['area_id' => $catalog['area2']])
            ->assertOk()
            ->assertJsonPath('data.area_id', $catalog['area2']);

        $this->assertSame($catalog['area2'], (int) DB::table('supply_listings')->where('id', $openId)->value('area_id'));
        $this->assertSame($catalog['area2'], (int) DB::table('supply_listings')->where('id', $draftId)->value('area_id'));
        $this->assertSame($catalog['area1'], (int) DB::table('supply_listings')->where('id', $closedId)->value('area_id'));
        $this->assertSame($catalog['area1'], (int) DB::table('supply_listings')->where('id', $deletedId)->value('area_id'));
    }

    /**
     * ADR-0004 (S2-Q2): Đổi farm.area_id chỉ đồng bộ tin cấp farm (raft_id IS NULL) chưa closed & chưa soft-delete.
     */
    public function test_updating_farm_area_syncs_only_non_closed_non_deleted_farm_level_listings(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-sync-farm@example.test', $catalog['area1']);
        $raft = $this->createRaft($farm, $catalog['area1'], 'BE-KEEP');
        $token = $this->issueToken($farmer);

        $farmOpenId = $this->insertListing($farm->id, $catalog, ['raft_id' => null, 'area_id' => $catalog['area1'], 'status' => 'open']);
        $farmClosedId = $this->insertListing($farm->id, $catalog, ['raft_id' => null, 'area_id' => $catalog['area1'], 'status' => 'closed']);
        $farmDeletedId = $this->insertListing($farm->id, $catalog, ['raft_id' => null, 'area_id' => $catalog['area1'], 'status' => 'draft', 'deleted_at' => now()]);
        $raftOpenId = $this->insertListing($farm->id, $catalog, ['raft_id' => $raft->id, 'area_id' => $catalog['area1'], 'status' => 'open']);

        $this->withToken($token)
            ->patchJson('/api/v1/farmer/farm', ['area_id' => $catalog['area2']])
            ->assertOk()
            ->assertJsonPath('data.area_id', $catalog['area2']);

        $this->assertSame($catalog['area2'], (int) DB::table('supply_listings')->where('id', $farmOpenId)->value('area_id'));
        $this->assertSame($catalog['area1'], (int) DB::table('supply_listings')->where('id', $farmClosedId)->value('area_id'));
        $this->assertSame($catalog['area1'], (int) DB::table('supply_listings')->where('id', $farmDeletedId)->value('area_id'));
        $this->assertSame($catalog['area1'], (int) DB::table('supply_listings')->where('id', $raftOpenId)->value('area_id'));
    }

    /**
     * ADR-0004 (S2-Q5): Ngừng sử dụng bè (active -> inactive) ghi audit raft.deactivated, chuyển các tin open gắn bè về pending_review
     * kèm audit listing.returned_to_pending_review cho từng tin, giữ nguyên tin closed/draft; không ghi audit giả khi lặp 409.
     */
    public function test_deactivating_raft_returns_open_listings_to_pending_review_and_records_audits(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-deact@example.test', $catalog['area1']);
        $raft = $this->createRaft($farm, $catalog['area1'], 'BE-DEACT');
        $token = $this->issueToken($farmer);

        $open1 = $this->insertListing($farm->id, $catalog, ['raft_id' => $raft->id, 'status' => 'open']);
        $open2 = $this->insertListing($farm->id, $catalog, ['raft_id' => $raft->id, 'status' => 'open']);
        $closed = $this->insertListing($farm->id, $catalog, ['raft_id' => $raft->id, 'status' => 'closed']);
        $draft = $this->insertListing($farm->id, $catalog, ['raft_id' => $raft->id, 'status' => 'draft']);

        $this->withToken($token)
            ->postJson('/api/v1/farmer/rafts/'.$raft->id.'/deactivate')
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertSame('pending_review', DB::table('supply_listings')->where('id', $open1)->value('status'));
        $this->assertSame('pending_review', DB::table('supply_listings')->where('id', $open2)->value('status'));
        $this->assertSame('closed', DB::table('supply_listings')->where('id', $closed)->value('status'));
        $this->assertSame('draft', DB::table('supply_listings')->where('id', $draft)->value('status'));

        $raftAudit = DB::table('audit_logs')
            ->where('action', AuditAction::RaftDeactivated->value)
            ->where('entity_id', $raft->id)
            ->first();
        $this->assertNotNull($raftAudit);
        $this->assertSame($farmer->id, (int) $raftAudit->actor_user_id);
        $this->assertSame('raft', $raftAudit->entity_type);

        $listingAudits = DB::table('audit_logs')
            ->where('action', AuditAction::ListingReturnedToPendingReview->value)
            ->orderBy('entity_id')
            ->get();
        $this->assertCount(2, $listingAudits);
        $this->assertSame([$open1, $open2], $listingAudits->pluck('entity_id')->map(static fn (mixed $v): int => (int) $v)->all());
        foreach ($listingAudits as $audit) {
            $this->assertSame($farmer->id, (int) $audit->actor_user_id);
            $this->assertSame('supply_listing', $audit->entity_type);
            $oldVals = json_decode((string) $audit->old_values, true);
            $newVals = json_decode((string) $audit->new_values, true);
            $this->assertSame('open', $oldVals['status'] ?? null);
            $this->assertSame('pending_review', $newVals['status'] ?? null);
        }

        // Gọi deactivate lần 2 (409) không tạo thêm audit giả
        $this->withToken($token)
            ->postJson('/api/v1/farmer/rafts/'.$raft->id.'/deactivate')
            ->assertConflict();
        $this->assertSame(1, DB::table('audit_logs')->where('action', AuditAction::RaftDeactivated->value)->count());
    }

    public function test_deactivating_raft_rolls_back_raft_listings_and_audits_on_transaction_failure(): void
    {
        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('supply-rollback@example.test', $catalog['area1']);
        $raft = $this->createRaft($farm, $catalog['area1'], 'BE-ROLLBACK');
        $openId = $this->insertListing($farm->id, $catalog, ['raft_id' => $raft->id, 'status' => 'open']);
        $token = $this->issueToken($farmer);

        $auditCreateCount = 0;
        Event::listen(
            'eloquent.creating: '.AuditLog::class,
            static function () use (&$auditCreateCount): void {
                $auditCreateCount++;
                if ($auditCreateCount >= 2) {
                    throw new RuntimeException('Simulated failure on second audit log');
                }
            }
        );

        $this->withToken($token)
            ->postJson('/api/v1/farmer/rafts/'.$raft->id.'/deactivate')
            ->assertStatus(500);

        $this->assertSame('active', DB::table('rafts')->where('id', $raft->id)->value('status'));
        $this->assertSame('open', DB::table('supply_listings')->where('id', $openId)->value('status'));
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_auth_role_inactive_and_idor_guards_protect_all_listing_endpoints(): void
    {
        $catalog = $this->seedCatalog();
        [, $farmA] = $this->createFarmerWithFarm('supply-idor-a@example.test', $catalog['area1']);
        [$farmerB] = $this->createFarmerWithFarm('supply-idor-b@example.test', $catalog['area1']);
        $listingA = $this->insertListing($farmA->id, $catalog, ['status' => 'draft', 'title' => 'Tin gốc Farmer A']);

        // Unauthenticated without Accept -> 401 JSON
        $this->get(self::LISTINGS_ENDPOINT)->assertUnauthorized()->assertJsonStructure(['message']);
        $this->post(self::LISTINGS_ENDPOINT)->assertUnauthorized()->assertJsonStructure(['message']);
        $this->get(self::LISTINGS_ENDPOINT.'/'.$listingA)->assertUnauthorized()->assertJsonStructure(['message']);

        // IDOR: Farmer B blocked on all item endpoints -> 403
        $tokenB = $this->issueToken($farmerB);
        Auth::forgetGuards();
        $this->withToken($tokenB)->getJson(self::LISTINGS_ENDPOINT.'/'.$listingA)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenB)->patchJson(self::LISTINGS_ENDPOINT.'/'.$listingA, ['title' => 'Chiếm tin'])->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenB)->patchJson(self::LISTINGS_ENDPOINT.'/'.$listingA.'/quantity', ['available_quantity_kg' => '1'])->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenB)->postJson(self::LISTINGS_ENDPOINT.'/'.$listingA.'/submit')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenB)->postJson(self::LISTINGS_ENDPOINT.'/'.$listingA.'/mark-sold-out')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenB)->postJson(self::LISTINGS_ENDPOINT.'/'.$listingA.'/reopen')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenB)->postJson(self::LISTINGS_ENDPOINT.'/'.$listingA.'/close')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenB)->deleteJson(self::LISTINGS_ENDPOINT.'/'.$listingA)->assertForbidden();

        $this->assertSame('Tin gốc Farmer A', DB::table('supply_listings')->where('id', $listingA)->value('title'));
        $this->assertNull(DB::table('supply_listings')->where('id', $listingA)->value('deleted_at'));

        // Non-farmer roles & locked farmer -> 403
        foreach ([RoleCode::Trader, RoleCode::Customer, RoleCode::Admin] as $role) {
            $user = $this->createUser($role, strtolower($role->value).'-supply@example.test');
            Auth::forgetGuards();
            $this->withToken($this->issueToken($user))->getJson(self::LISTINGS_ENDPOINT)->assertForbidden();
        }

        $farmerB->status = UserStatus::Locked;
        $farmerB->save();
        Auth::forgetGuards();
        $this->withToken($tokenB)->getJson(self::LISTINGS_ENDPOINT)->assertForbidden();
    }

    /**
     * @return array{area1: int, area2: int, species1: int, species2: int, size1: int}
     */
    private function seedCatalog(): array
    {
        $this->seed(CatalogSeeder::class);

        return [
            'area1' => (int) Area::query()->where('code', 'PHUONG_XUAN_DAI')->value('id'),
            'area2' => (int) Area::query()->where('code', 'PHUONG_SONG_CAU')->value('id'),
            'species1' => (int) LobsterSpecies::query()->where('code', 'TOM_HUM_XANH')->value('id'),
            'species2' => (int) LobsterSpecies::query()->where('code', 'TOM_HUM_BONG')->value('id'),
            'size1' => (int) SizeGrade::query()->where('code', 'G300_399')->value('id'),
        ];
    }

    /**
     * @param  array{area1: int, area2: int, species1: int, species2: int, size1: int}  $catalog
     * @return array<string, mixed>
     */
    private function validPayload(array $catalog): array
    {
        return [
            'raft_id' => null,
            'species_id' => $catalog['species1'],
            'size_grade_id' => $catalog['size1'],
            'title' => 'Tôm hùm xanh tươi sống Sông Cầu',
            'description' => 'Nuôi lồng bè tự nhiên',
            'reference_price' => 1350000,
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
            'expected_harvest_date' => '2026-12-25',
        ];
    }

    /**
     * @param  array{area1: int, area2: int, species1: int, species2: int, size1: int}  $catalog
     * @param  array<string, mixed>  $overrides
     */
    private function insertListing(int $farmId, array $catalog, array $overrides = []): int
    {
        $now = now();

        return (int) DB::table('supply_listings')->insertGetId(array_merge([
            'farm_id' => $farmId,
            'raft_id' => null,
            'species_id' => $catalog['species1'],
            'size_grade_id' => $catalog['size1'],
            'area_id' => $catalog['area1'],
            'title' => 'Tôm hùm mẫu Sông Cầu',
            'description' => 'Mô tả mẫu',
            'reference_price' => '1200000',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
            'expected_harvest_date' => '2026-12-20',
            'status' => 'draft',
            'rejected_reason' => null,
            'published_at' => null,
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
        RaftStatus $status = RaftStatus::Active,
        ?float $lat = null,
        ?float $lng = null,
    ): Raft {
        $raft = new Raft([
            'code' => $code,
            'name' => 'Bè '.$code,
            'area_id' => $areaId,
            'latitude' => $lat,
            'longitude' => $lng,
            'note' => 'Ghi chú nội bộ',
        ]);
        $raft->farm_id = $farm->id;
        $raft->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft->status = $status;
        $raft->save();

        return $raft;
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
            'full_name' => 'Supply Test '.$roleCode->value,
            'email' => $email,
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()->where('code', $roleCode->value)->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }

    private function issueToken(User $user): string
    {
        return $user->createToken('test-device')->plainTextToken;
    }
}
