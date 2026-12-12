<?php

declare(strict_types=1);

namespace Tests\Feature\Supply;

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicSupplySearchApiTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_LISTINGS_ENDPOINT = '/api/v1/supply-listings';

    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8b8AAAAASUVORK5CYII=';

    /**
     * US10, FR19, BR05: Endpoint công khai không cần đăng nhập; chỉ trả tin open,
     * chưa xóa mềm và thuộc hộ nuôi chưa xóa mềm; số lượng là chuỗi 3 số lẻ.
     */
    public function test_public_search_is_accessible_without_auth_and_returns_only_open_non_deleted_listings_from_active_farms(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [, $activeFarm] = $this->createFarmerWithFarm('farmer-pub-open@example.test', $catalog['area1']);
        [, $deletedFarm] = $this->createFarmerWithFarm('farmer-pub-del@example.test', $catalog['area1']);
        DB::table('farms')->where('id', $deletedFarm->id)->update(['deleted_at' => now()]);

        $openId = $this->insertListing($activeFarm->id, $catalog, [
            'title' => 'Tôm hùm xanh đang mở bán công khai',
            'status' => 'open',
            'expected_quantity_kg' => '150.500',
            'available_quantity_kg' => '120.250',
            'reference_price' => 1450000,
            'expected_harvest_date' => '2026-12-25',
            'published_at' => now()->subHour(),
        ]);
        $this->insertImage($openId, 0, true);

        foreach (['draft', 'pending_review', 'sold_out', 'rejected', 'hidden', 'closed'] as $nonOpenStatus) {
            $this->insertListing($activeFarm->id, $catalog, [
                'title' => 'Tin không công khai '.$nonOpenStatus,
                'status' => $nonOpenStatus,
            ]);
        }

        $this->insertListing($activeFarm->id, $catalog, [
            'title' => 'Tin open đã xóa mềm',
            'status' => 'open',
            'deleted_at' => now(),
        ]);

        $this->insertListing($deletedFarm->id, $catalog, [
            'title' => 'Tin open thuộc hộ nuôi đã xóa mềm',
            'status' => 'open',
        ]);

        $response = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'title',
                        'reference_price',
                        'expected_quantity_kg',
                        'available_quantity_kg',
                        'expected_harvest_date',
                        'status',
                        'published_at',
                        'area' => ['id', 'code', 'name', 'level'],
                        'species' => ['id', 'code', 'name'],
                        'size_grade' => ['id', 'code', 'name', 'min_weight_g', 'max_weight_g'],
                        'farm' => ['id', 'name', 'verification_status', 'verified_at'],
                        'cover_image' => ['id', 'url'],
                    ],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);

        $this->assertSame([$openId], array_column($response->json('data'), 'id'));
        $this->assertSame(1, $response->json('meta.total'));
        $this->assertSame('150.500', $response->json('data.0.expected_quantity_kg'));
        $this->assertSame('120.250', $response->json('data.0.available_quantity_kg'));
        $this->assertSame(1450000, $response->json('data.0.reference_price'));
        $this->assertSame('open', $response->json('data.0.status'));
    }

    /**
     * BR23, BR24, NFR15, AC18: Tuyệt đối không lộ tọa độ bè nuôi, ghi chú bè,
     * SĐT/địa chỉ/đại diện hộ nuôi, tài liệu xác minh hay cloudinary_public_id.
     */
    public function test_public_search_never_exposes_private_farm_raft_coordinates_or_verification_data(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('farmer-privacy@example.test', $catalog['area1'], [
            'name' => 'Hộ nuôi Xuân Đài Minh Bạch',
            'representative_name' => 'Nguyễn Văn Bí Mật',
            'phone' => '0905999888',
            'address' => 'Số 99 Đường Riêng Tư, Phường Xuân Đài',
        ]);
        $raft = $this->createRaft($farm, $catalog['area1'], 'BE-PRIV', 13.4512345, 109.2234567);

        $verifReqId = (int) DB::table('verification_requests')->insertGetId([
            'farm_id' => $farm->id,
            'status' => 'approved',
            'submitted_at' => now()->subDays(2),
            'reviewed_at' => now()->subDay(),
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDay(),
        ]);
        DB::table('verification_documents')->insert([
            'request_id' => $verifReqId,
            'doc_type' => 'id_card',
            'storage_disk' => 'private',
            'storage_path' => 'verification/1/1/secret-cccd.pdf',
            'original_name' => 'secret-cccd.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 4096,
            'created_at' => now()->subDays(2),
        ]);

        $listingId = $this->insertListing($farm->id, $catalog, [
            'raft_id' => $raft->id,
            'area_id' => $catalog['area1'],
            'status' => 'open',
            'rejected_reason' => 'Ghi chú nội bộ cũ',
        ]);
        $this->insertImage($listingId, 0, false);
        $coverId = $this->insertImage($listingId, 1, true);

        $response = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT)->assertOk();
        $item = $response->json('data.0');
        $rawBody = (string) $response->getContent();

        $this->assertSame($coverId, $item['cover_image']['id']);
        $this->assertArrayNotHasKey('cloudinary_public_id', $item['cover_image']);

        foreach ([
            'raft',
            'raft_id',
            'latitude',
            'longitude',
            'location_visibility',
            'rejected_reason',
            'deleted_at',
            'verification_documents',
            'storage_path',
            'storage_disk',
        ] as $forbiddenKey) {
            $this->assertArrayNotHasKey($forbiddenKey, $item);
        }

        foreach (['phone', 'address', 'representative_name', 'owner_user_id', 'deleted_at'] as $forbiddenFarmKey) {
            $this->assertArrayNotHasKey($forbiddenFarmKey, $item['farm']);
        }

        $this->assertSame('Hộ nuôi Xuân Đài Minh Bạch', $item['farm']['name']);
        $this->assertSame('verified', $item['farm']['verification_status']);

        foreach ([
            '13.4512345',
            '109.2234567',
            '0905999888',
            'Số 99 Đường Riêng Tư',
            'Nguyễn Văn Bí Mật',
            'secret-cccd.pdf',
            'Ghi chú riêng tư của hộ',
            'Ghi chú nội bộ cũ',
        ] as $sensitiveText) {
            $this->assertStringNotContainsString($sensitiveText, $rawBody);
        }
    }

    /**
     * US11, FR20, FR21, FR23: Lọc theo loại tôm (species_id), kích cỡ (size_grade_id),
     * khu vực (area_id) đơn lẻ và kết hợp nhiều bộ lọc.
     */
    public function test_public_search_filters_by_species_size_grade_area_and_combined_criteria(): void
    {
        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('farmer-filter@example.test', $catalog['area1']);

        $listingA = $this->insertListing($farm->id, $catalog, [
            'title' => 'Lô A - Bông cỡ lớn Xuân Đài',
            'species_id' => $catalog['species1'],
            'size_grade_id' => $catalog['grade1'],
            'area_id' => $catalog['area1'],
            'status' => 'open',
        ]);
        $listingB = $this->insertListing($farm->id, $catalog, [
            'title' => 'Lô B - Xanh cỡ vừa Sông Cầu',
            'species_id' => $catalog['species2'],
            'size_grade_id' => $catalog['grade2'],
            'area_id' => $catalog['area2'],
            'status' => 'open',
        ]);
        $listingC = $this->insertListing($farm->id, $catalog, [
            'title' => 'Lô C - Bông cỡ vừa Sông Cầu',
            'species_id' => $catalog['species1'],
            'size_grade_id' => $catalog['grade2'],
            'area_id' => $catalog['area2'],
            'status' => 'open',
        ]);

        $bySpecies = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?species_id='.$catalog['species1'])->assertOk();
        $this->assertEqualsCanonicalizing([$listingA, $listingC], array_column($bySpecies->json('data'), 'id'));

        $byGrade = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?size_grade_id='.$catalog['grade2'])->assertOk();
        $this->assertEqualsCanonicalizing([$listingB, $listingC], array_column($byGrade->json('data'), 'id'));

        $byArea = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?area_id='.$catalog['area1'])->assertOk();
        $this->assertSame([$listingA], array_column($byArea->json('data'), 'id'));

        $combined = $this->getJson(
            self::PUBLIC_LISTINGS_ENDPOINT.'?species_id='.$catalog['species1']
            .'&size_grade_id='.$catalog['grade2']
            .'&area_id='.$catalog['area2']
        )->assertOk();
        $this->assertSame([$listingC], array_column($combined->json('data'), 'id'));
    }

    /**
     * FR22: Lọc theo khoảng số lượng còn lại (min_qty, max_qty) hỗ trợ DECIMAL(12,3).
     */
    public function test_public_search_filters_by_decimal_quantity_range(): void
    {
        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('farmer-qty@example.test', $catalog['area1']);

        $small = $this->insertListing($farm->id, $catalog, [
            'expected_quantity_kg' => '20.000',
            'available_quantity_kg' => '10.500',
            'status' => 'open',
        ]);
        $medium = $this->insertListing($farm->id, $catalog, [
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '50.250',
            'status' => 'open',
        ]);
        $large = $this->insertListing($farm->id, $catalog, [
            'expected_quantity_kg' => '200.000',
            'available_quantity_kg' => '120.750',
            'status' => 'open',
        ]);

        $minOnly = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?min_qty=50.25')->assertOk();
        $this->assertEqualsCanonicalizing([$medium, $large], array_column($minOnly->json('data'), 'id'));

        $maxOnly = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?max_qty=50.250')->assertOk();
        $this->assertEqualsCanonicalizing([$small, $medium], array_column($maxOnly->json('data'), 'id'));

        $between = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?min_qty=10.501&max_qty=120.749')->assertOk();
        $this->assertSame([$medium], array_column($between->json('data'), 'id'));

        $exact = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?min_qty=50.250&max_qty=50.250')->assertOk();
        $this->assertSame([$medium], array_column($exact->json('data'), 'id'));
    }

    /**
     * FR19, AC08: Tìm từ khóa q bằng LIKE có escape %, _, \ trên title, description và lobster_species.name;
     * kiểm tra tiếng Việt có dấu/không dấu, ký tự đặc biệt và từ khóa không tồn tại.
     */
    public function test_public_search_keyword_matches_title_description_and_species_name_with_escaped_special_characters(): void
    {
        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('farmer-kw@example.test', $catalog['area1']);

        $titleMatch = $this->insertListing($farm->id, $catalog, [
            'species_id' => $catalog['species1'],
            'title' => 'Tôm tuyển chọn Vịnh Xuân Đài thượng hạng',
            'description' => 'Thu hoạch sáng sớm.',
            'status' => 'open',
        ]);
        $descMatch = $this->insertListing($farm->id, $catalog, [
            'species_id' => $catalog['species1'],
            'title' => 'Lô hàng xuất bán cuối tuần',
            'description' => 'Nuôi lồng nước sâu tự nhiên không kháng sinh.',
            'status' => 'open',
        ]);
        $speciesMatch = $this->insertListing($farm->id, $catalog, [
            'species_id' => $catalog['species2'], // Tôm hùm xanh
            'title' => 'Lô nuôi đợt tháng 12',
            'description' => 'Hàng tươi sống giao tận bè.',
            'status' => 'open',
        ]);
        $specialChars = $this->insertListing($farm->id, $catalog, [
            'species_id' => $catalog['species1'],
            'title' => 'Ưu đãi 10% lô_mẫu \\ đặc biệt',
            'description' => 'Ký tự đặc biệt.',
            'status' => 'open',
        ]);

        // 1. Có dấu khớp title
        $resAccented = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?q='.urlencode('Xuân Đài'))->assertOk();
        $this->assertSame([$titleMatch], array_column($resAccented->json('data'), 'id'));

        // 2. Không dấu theo collation utf8mb4_0900_ai_ci / utf8mb4_unicode_ci
        $resUnaccented = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?q='.urlencode('Xuan Dai'))->assertOk();
        $this->assertSame([$titleMatch], array_column($resUnaccented->json('data'), 'id'));

        // 3. Khớp description
        $resDesc = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?q='.urlencode('kháng sinh'))->assertOk();
        $this->assertSame([$descMatch], array_column($resDesc->json('data'), 'id'));

        // 4. Khớp lobster_species.name (Tôm hùm xanh)
        $resSpecies = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?q='.urlencode('hùm xanh'))->assertOk();
        $this->assertSame([$speciesMatch], array_column($resSpecies->json('data'), 'id'));

        // 5. Escape ký tự wildcard %, _ và \ (tuyệt đối không khớp toàn bộ bảng)
        $resPercent = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?q='.urlencode('%'))->assertOk();
        $this->assertSame([$specialChars], array_column($resPercent->json('data'), 'id'));

        $resUnderscore = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?q='.urlencode('_'))->assertOk();
        $this->assertSame([$specialChars], array_column($resUnderscore->json('data'), 'id'));

        $resBackslash = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?q='.urlencode('\\'))->assertOk();
        $this->assertSame([$specialChars], array_column($resBackslash->json('data'), 'id'));

        // 6. Từ khóa không tồn tại trả 200 rỗng
        $resNotFound = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?q='.urlencode('khong_co_ket_qua_999'))->assertOk();
        $this->assertSame([], $resNotFound->json('data'));
        $this->assertSame(0, $resNotFound->json('meta.total'));
    }

    /**
     * Sắp xếp: newest (published_at DESC, id DESC), qty_desc (available_quantity_kg DESC, id DESC),
     * price_asc & price_desc (giá NULL luôn nằm cuối, tiêu chí phụ id DESC ổn định).
     */
    public function test_public_search_sorts_stably_with_null_prices_always_last(): void
    {
        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('farmer-sort@example.test', $catalog['area1']);

        $samePublishedAt = now()->subHours(2);

        $nullOlder = $this->insertListing($farm->id, $catalog, [
            'title' => 'Null price older ID',
            'reference_price' => null,
            'available_quantity_kg' => '200.000',
            'expected_quantity_kg' => '200.000',
            'published_at' => now()->subHours(5),
            'status' => 'open',
        ]);
        $midPrice = $this->insertListing($farm->id, $catalog, [
            'title' => 'Mid price',
            'reference_price' => 1450000,
            'available_quantity_kg' => '85.500',
            'expected_quantity_kg' => '100.000',
            'published_at' => $samePublishedAt,
            'status' => 'open',
        ]);
        $lowPrice = $this->insertListing($farm->id, $catalog, [
            'title' => 'Low price same published_at higher ID',
            'reference_price' => 900000,
            'available_quantity_kg' => '85.500',
            'expected_quantity_kg' => '100.000',
            'published_at' => $samePublishedAt,
            'status' => 'open',
        ]);
        $highPrice = $this->insertListing($farm->id, $catalog, [
            'title' => 'High price newest',
            'reference_price' => 2100000,
            'available_quantity_kg' => '10.000',
            'expected_quantity_kg' => '50.000',
            'published_at' => now()->subMinutes(10),
            'status' => 'open',
        ]);
        $nullNewer = $this->insertListing($farm->id, $catalog, [
            'title' => 'Null price newer ID',
            'reference_price' => null,
            'available_quantity_kg' => '40.000',
            'expected_quantity_kg' => '50.000',
            'published_at' => now()->subHours(3),
            'status' => 'open',
        ]);

        // Default / newest: published_at DESC, id DESC
        $newest = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT)->assertOk();
        $this->assertSame(
            [$highPrice, $lowPrice, $midPrice, $nullNewer, $nullOlder],
            array_column($newest->json('data'), 'id')
        );

        // qty_desc: available_quantity_kg DESC, id DESC
        $qtyDesc = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?sort=qty_desc')->assertOk();
        $this->assertSame(
            [$nullOlder, $lowPrice, $midPrice, $nullNewer, $highPrice],
            array_column($qtyDesc->json('data'), 'id')
        );

        // price_asc: non-null ASC, then NULL ordered by id DESC
        $priceAsc = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?sort=price_asc')->assertOk();
        $this->assertSame(
            [$lowPrice, $midPrice, $highPrice, $nullNewer, $nullOlder],
            array_column($priceAsc->json('data'), 'id')
        );

        // price_desc: non-null DESC, then NULL ordered by id DESC
        $priceDesc = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?sort=price_desc')->assertOk();
        $this->assertSame(
            [$highPrice, $midPrice, $lowPrice, $nullNewer, $nullOlder],
            array_column($priceDesc->json('data'), 'id')
        );
    }

    /**
     * Phân trang mặc định per_page=12, tùy chỉnh per_page=3 (Section 4 trang chủ) và chống N+1.
     */
    public function test_public_search_paginates_with_default_12_and_prevents_n_plus_one_queries(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [, $farm1] = $this->createFarmerWithFarm('farmer-pg1@example.test', $catalog['area1']);
        [, $farm2] = $this->createFarmerWithFarm('farmer-pg2@example.test', $catalog['area2']);

        for ($i = 1; $i <= 15; $i++) {
            $listingId = $this->insertListing($i % 2 === 0 ? $farm2->id : $farm1->id, $catalog, [
                'title' => 'Tin công khai số '.$i,
                'area_id' => $i % 2 === 0 ? $catalog['area2'] : $catalog['area1'],
                'published_at' => now()->subMinutes(20 - $i),
                'status' => 'open',
            ]);
            $this->insertImage($listingId, 0, true);
            $this->insertImage($listingId, 1, false);
        }

        $previousLazyLoading = Model::preventsLazyLoading();
        Model::preventLazyLoading(true);
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $page1 = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT)->assertOk();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            Model::preventLazyLoading($previousLazyLoading);
        }

        $this->assertCount(12, $page1->json('data'));
        $this->assertSame(12, $page1->json('meta.per_page'));
        $this->assertSame(15, $page1->json('meta.total'));
        $this->assertSame(2, $page1->json('meta.last_page'));
        $this->assertLessThanOrEqual(8, count($queries), 'Expected eager loading without N+1 queries.');

        $homePreview = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?per_page=3&page=1')->assertOk();
        $page2 = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'?per_page=3&page=2')->assertOk();

        $this->assertCount(3, $homePreview->json('data'));
        $this->assertCount(3, $page2->json('data'));
        $this->assertSame(5, $page2->json('meta.last_page'));
        $this->assertSame(
            [],
            array_intersect(
                array_column($homePreview->json('data'), 'id'),
                array_column($page2->json('data'), 'id')
            )
        );
    }

    /**
     * Validation 422 JSON tiếng Việt ngay cả khi client không gửi header Accept: application/json.
     */
    #[DataProvider('invalidQueryProvider')]
    public function test_public_search_rejects_invalid_query_parameters_with_422_without_accept_header(
        string $queryString,
        string $expectedErrorKey,
    ): void {
        $response = $this->get(self::PUBLIC_LISTINGS_ENDPOINT.'?'.$queryString);

        $response->assertStatus(422)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors([$expectedErrorKey]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidQueryProvider(): array
    {
        return [
            'keyword exceeds 100 chars' => ['q='.str_repeat('a', 101), 'q'],
            'non-positive species_id' => ['species_id=0', 'species_id'],
            'non-integer size_grade_id' => ['size_grade_id=abc', 'size_grade_id'],
            'negative area_id' => ['area_id=-1', 'area_id'],
            'negative min_qty' => ['min_qty=-5', 'min_qty'],
            'min_qty more than 3 decimals' => ['min_qty=10.1234', 'min_qty'],
            'max_qty non-numeric' => ['max_qty=muoi', 'max_qty'],
            'max_qty less than min_qty' => ['min_qty=50.000&max_qty=49.999', 'max_qty'],
            'invalid sort option' => ['sort=invalid_order', 'sort'],
            'per_page below min' => ['per_page=0', 'per_page'],
            'per_page above 50' => ['per_page=51', 'per_page'],
            'page below 1' => ['page=0', 'page'],
        ];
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
            'available_quantity_kg' => '80.000',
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

    private function insertImage(int $listingId, int $sortOrder = 0, bool $isCover = false): int
    {
        $relativePath = 'supply-images/'.$listingId.'/'.uniqid('pub-', true).'.png';
        Storage::disk('public')->put($relativePath, (string) base64_decode(self::VALID_PNG_BASE64, true));

        return (int) DB::table('supply_images')->insertGetId([
            'listing_id' => $listingId,
            'url' => $relativePath,
            'cloudinary_public_id' => null,
            'sort_order' => $sortOrder,
            'is_cover' => $isCover ? 1 : 0,
            'created_at' => now(),
        ]);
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

    /**
     * @param  array<string, mixed>  $farmOverrides
     * @return array{0: User, 1: Farm}
     */
    private function createFarmerWithFarm(string $email, int $areaId, array $farmOverrides = []): array
    {
        $farmer = new User([
            'full_name' => 'Farmer Public Test',
            'email' => $email,
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $farmer->role_id = (int) Role::query()->where('code', RoleCode::Farmer->value)->value('id');
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $farm = new Farm(array_merge([
            'name' => 'Hộ nuôi '.$email,
            'representative_name' => 'Nguyễn Văn Đại Diện',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ], $farmOverrides));
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->verified_at = now();
        $farm->save();

        return [$farmer, $farm];
    }
}
