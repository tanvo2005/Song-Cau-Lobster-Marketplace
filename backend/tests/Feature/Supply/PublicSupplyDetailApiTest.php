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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicSupplyDetailApiTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_LISTINGS_ENDPOINT = '/api/v1/supply-listings';

    private const NOT_FOUND_MESSAGE = 'Không tìm thấy dữ liệu yêu cầu.';

    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8b8AAAAASUVORK5CYII=';

    /**
     * US12, FR25: Guest truy cập chi tiết tin open hợp lệ nhận 200 với đầy đủ hợp đồng công khai,
     * gồm description, DECIMAL(12,3), ngày Y-m-d, species.scientific_name, farm.description, farm.area.
     */
    public function test_public_detail_returns_200_with_full_public_contract_for_open_listing(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('farmer-detail-open@example.test', $catalog['area1'], [
            'name' => 'Hộ nuôi Vịnh Xuân Đài',
            'description' => 'Hộ nuôi tôm hùm lồng bè truyền thống hơn 15 năm tại Sông Cầu.',
        ]);
        $raft = $this->createRaft($farm, $catalog['area2'], 'BE-XD-01', 13.4567891, 109.2234567);

        $listingId = $this->insertListing($farm->id, $catalog, [
            'raft_id' => $raft->id,
            'area_id' => $catalog['area2'],
            'species_id' => $catalog['species2'],
            'size_grade_id' => $catalog['grade2'],
            'title' => 'Tôm hùm xanh loại đẹp xuất bán trong tuần',
            'description' => 'Tôm khỏe, nuôi vùng nước sạch, giao sống tận nơi tại Sông Cầu.',
            'reference_price' => 1450000,
            'expected_quantity_kg' => '150.500',
            'available_quantity_kg' => '120.250',
            'expected_harvest_date' => '2026-12-25',
            'status' => 'open',
            'published_at' => now()->subHours(2),
            'updated_at' => now()->subHour(),
        ]);
        $coverId = $this->insertImage($listingId, 0, true);

        $species = LobsterSpecies::query()->findOrFail($catalog['species2']);
        $listingArea = Area::query()->findOrFail($catalog['area2']);
        $farmArea = Area::query()->findOrFail($catalog['area1']);

        $response = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$listingId)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'title',
                    'description',
                    'reference_price',
                    'expected_quantity_kg',
                    'available_quantity_kg',
                    'expected_harvest_date',
                    'status',
                    'published_at',
                    'updated_at',
                    'area' => ['id', 'code', 'name', 'level'],
                    'species' => ['id', 'code', 'name', 'scientific_name'],
                    'size_grade' => ['id', 'code', 'name', 'min_weight_g', 'max_weight_g'],
                    'farm' => [
                        'id',
                        'name',
                        'description',
                        'verification_status',
                        'verified_at',
                        'area' => ['id', 'code', 'name', 'level'],
                    ],
                    'cover_image' => ['id', 'url'],
                    'images' => [
                        '*' => ['id', 'listing_id', 'url', 'sort_order', 'is_cover', 'created_at'],
                    ],
                ],
            ]);

        $response->assertJsonPath('data.id', $listingId)
            ->assertJsonPath('data.title', 'Tôm hùm xanh loại đẹp xuất bán trong tuần')
            ->assertJsonPath('data.description', 'Tôm khỏe, nuôi vùng nước sạch, giao sống tận nơi tại Sông Cầu.')
            ->assertJsonPath('data.reference_price', 1450000)
            ->assertJsonPath('data.expected_quantity_kg', '150.500')
            ->assertJsonPath('data.available_quantity_kg', '120.250')
            ->assertJsonPath('data.expected_harvest_date', '2026-12-25')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.area.id', $listingArea->id)
            ->assertJsonPath('data.area.code', $listingArea->code)
            ->assertJsonPath('data.species.id', $species->id)
            ->assertJsonPath('data.species.scientific_name', $species->scientific_name)
            ->assertJsonPath('data.farm.id', $farm->id)
            ->assertJsonPath('data.farm.name', 'Hộ nuôi Vịnh Xuân Đài')
            ->assertJsonPath('data.farm.description', 'Hộ nuôi tôm hùm lồng bè truyền thống hơn 15 năm tại Sông Cầu.')
            ->assertJsonPath('data.farm.verification_status', FarmVerificationStatus::Verified->value)
            ->assertJsonPath('data.farm.area.id', $farmArea->id)
            ->assertJsonPath('data.farm.area.code', $farmArea->code)
            ->assertJsonPath('data.cover_image.id', $coverId);

        $this->assertIsInt($response->json('data.reference_price'));
        $this->assertIsString($response->json('data.expected_quantity_kg'));
        $this->assertIsString($response->json('data.available_quantity_kg'));
        $this->assertNotNull($response->json('data.published_at'));
        $this->assertNotNull($response->json('data.updated_at'));

        // Kiểm tra thêm các trường nullable (reference_price, expected_harvest_date, description, farm.description).
        [, $minimalFarm] = $this->createFarmerWithFarm('farmer-detail-nulls@example.test', $catalog['area1'], [
            'description' => null,
        ]);
        $minimalListingId = $this->insertListing($minimalFarm->id, $catalog, [
            'description' => null,
            'reference_price' => null,
            'expected_harvest_date' => null,
            'status' => 'open',
        ]);

        $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$minimalListingId)
            ->assertOk()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.reference_price', null)
            ->assertJsonPath('data.expected_harvest_date', null)
            ->assertJsonPath('data.farm.description', null);
    }

    /**
     * API hoàn toàn công khai: Guest và mọi vai trò đăng nhập (FARMER chủ tin, FARMER khác,
     * TRADER, CUSTOMER, ADMIN) đều nhận cùng payload và không có owner_user_id hay is_owner.
     */
    public function test_public_detail_is_accessible_by_all_roles_with_identical_payload_and_no_owner_flags(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$ownerFarmer, $farm] = $this->createFarmerWithFarm('owner-detail@example.test', $catalog['area1']);
        [$otherFarmer] = $this->createFarmerWithFarm('other-farmer-detail@example.test', $catalog['area2']);
        $trader = $this->createUserWithRole('trader-detail@example.test', RoleCode::Trader);
        $customer = $this->createUserWithRole('customer-detail@example.test', RoleCode::Customer);
        $admin = $this->createUserWithRole('admin-detail@example.test', RoleCode::Admin);

        $listingId = $this->insertListing($farm->id, $catalog, [
            'status' => 'open',
        ]);
        $this->insertImage($listingId, 0, true);

        $guestPayload = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$listingId)
            ->assertOk()
            ->json('data');

        $this->assertArrayNotHasKey('is_owner', $guestPayload);
        $this->assertArrayNotHasKey('owner_user_id', $guestPayload['farm']);

        foreach ([$ownerFarmer, $otherFarmer, $trader, $customer, $admin] as $user) {
            Auth::forgetGuards();
            $token = $user->createToken('test-detail')->plainTextToken;

            $rolePayload = $this->withToken($token)
                ->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$listingId)
                ->assertOk()
                ->json('data');

            $this->assertSame($guestPayload, $rolePayload);
        }
    }

    /**
     * Hình ảnh sắp xếp theo sort_order ASC, id ASC; cover_image khớp ảnh is_cover=true
     * hoặc ảnh đầu tiên theo thứ tự nếu không có cờ is_cover; URL là URL công khai.
     */
    public function test_public_detail_returns_images_sorted_by_sort_order_and_id_with_consistent_cover_image(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('farmer-detail-imgs@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'open']);

        $imgOrder2 = $this->insertImage($listingId, 2, false);
        $imgOrder1Cover = $this->insertImage($listingId, 1, true);
        $imgOrder1Second = $this->insertImage($listingId, 1, false);
        $imgOrder0 = $this->insertImage($listingId, 0, false);

        $response = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$listingId)
            ->assertOk();

        /** @var array<int, array<string, mixed>> $images */
        $images = $response->json('data.images');
        $this->assertCount(4, $images);
        $this->assertSame(
            [$imgOrder0, $imgOrder1Cover, $imgOrder1Second, $imgOrder2],
            array_column($images, 'id')
        );
        $this->assertSame($imgOrder1Cover, $response->json('data.cover_image.id'));

        $coverInImages = null;
        foreach ($images as $image) {
            if ($image['id'] === $imgOrder1Cover) {
                $coverInImages = $image;
                break;
            }
        }
        $this->assertNotNull($coverInImages);
        $this->assertSame($coverInImages['url'], $response->json('data.cover_image.url'));
        $this->assertStringContainsString('/storage/supply-images/'.$listingId.'/', (string) $coverInImages['url']);

        foreach ($images as $image) {
            $this->assertArrayNotHasKey('cloudinary_public_id', $image);
            $this->assertStringContainsString('/storage/supply-images/'.$listingId.'/', (string) $image['url']);
        }

        // Trường hợp không có ảnh nào gắn is_cover=true: cover_image rơi về ảnh đầu tiên theo sort_order ASC, id ASC.
        $fallbackListingId = $this->insertListing($farm->id, $catalog, ['status' => 'open']);
        $lateImg = $this->insertImage($fallbackListingId, 2, false);
        $firstImg = $this->insertImage($fallbackListingId, 0, false);

        $fallbackResponse = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$fallbackListingId)
            ->assertOk();

        $this->assertSame([$firstImg, $lateImg], array_column($fallbackResponse->json('data.images'), 'id'));
        $this->assertSame($firstImg, $fallbackResponse->json('data.cover_image.id'));
    }

    /**
     * Tin open không có ảnh trả images: [] và cover_image: null.
     */
    public function test_public_detail_returns_empty_images_and_null_cover_image_when_listing_has_no_images(): void
    {
        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('farmer-detail-noimg@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'open']);

        $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$listingId)
            ->assertOk()
            ->assertJsonPath('data.images', [])
            ->assertJsonPath('data.cover_image', null);
    }

    /**
     * BR23, BR24, NFR15, ADR-0004: Tuyệt đối không lộ thông tin riêng tư của farm,
     * tọa độ bè nuôi, tài liệu xác minh, lý do từ chối, lịch sử duyệt hay cloudinary_public_id
     * ở cả root lẫn mọi object lồng nhau.
     */
    public function test_public_detail_never_exposes_private_farm_raft_coordinates_reviews_or_verification_data(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        $admin = $this->createUserWithRole('admin-privacy-detail@example.test', RoleCode::Admin);
        [, $farm] = $this->createFarmerWithFarm('farmer-privacy-detail@example.test', $catalog['area1'], [
            'name' => 'Hộ nuôi Riêng Tư Chi Tiết',
            'representative_name' => 'Trần Văn Đại Diện Bí Mật',
            'phone' => '0912888777',
            'address' => 'Số 99 Đường Nội Bộ, Tổ 7, Xuân Đài',
            'description' => 'Mô tả công khai an toàn của hộ nuôi.',
        ]);

        $raft = $this->createRaft($farm, $catalog['area1'], 'BE-SECRET-DETAIL-99', 13.4567891, 109.2234567);

        $verificationRequestId = (int) DB::table('verification_requests')->insertGetId([
            'farm_id' => $farm->id,
            'status' => 'approved',
            'submitted_at' => now()->subDays(3),
            'reviewed_by' => $admin->id,
            'reviewed_at' => now()->subDays(2),
            'review_note' => 'Ghi chú nội bộ duyệt hồ sơ tuyệt mật',
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(2),
        ]);

        DB::table('verification_documents')->insert([
            'request_id' => $verificationRequestId,
            'doc_type' => 'id_card',
            'original_name' => 'cccd-mat-truoc-bi-mat.pdf',
            'storage_disk' => 'private',
            'storage_path' => 'verification/'.$farm->id.'/secret-cccd.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 123456,
            'created_at' => now()->subDays(3),
        ]);

        $listingId = $this->insertListing($farm->id, $catalog, [
            'raft_id' => $raft->id,
            'status' => 'open',
            'rejected_reason' => 'Lý do từ chối cũ không được lộ',
        ]);

        DB::table('listing_reviews')->insert([
            'listing_id' => $listingId,
            'admin_id' => $admin->id,
            'action' => 'approve',
            'reason' => 'Ghi chú kiểm duyệt nội bộ của admin',
            'created_at' => now()->subHour(),
        ]);

        $relativePath = 'supply-images/'.$listingId.'/public-photo.png';
        Storage::disk('public')->put($relativePath, (string) base64_decode(self::VALID_PNG_BASE64, true));
        DB::table('supply_images')->insert([
            'listing_id' => $listingId,
            'url' => $relativePath,
            'cloudinary_public_id' => 'secret-cloud-pub-id-999',
            'sort_order' => 0,
            'is_cover' => 1,
            'created_at' => now(),
        ]);

        $response = $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$listingId)
            ->assertOk();

        $data = $response->json('data');
        $rawContent = (string) $response->getContent();

        $forbiddenKeys = [
            'raft',
            'raft_id',
            'latitude',
            'longitude',
            'location_visibility',
            'phone',
            'address',
            'representative_name',
            'owner_user_id',
            'is_owner',
            'verification_requests',
            'verification_documents',
            'storage_path',
            'storage_disk',
            'rejected_reason',
            'closed_at',
            'deleted_at',
            'reviews',
            'cloudinary_public_id',
        ];

        $this->assertNoForbiddenKeysRecursively($data, $forbiddenKeys);

        // Kiểm tra thêm không lộ các giá trị bí mật trong toàn bộ nội dung JSON.
        foreach ([
            '0912888777',
            'Trần Văn Đại Diện Bí Mật',
            'Số 99 Đường Nội Bộ',
            '13.4567891',
            '109.2234567',
            'BE-SECRET-DETAIL-99',
            'secret-cccd.pdf',
            'Ghi chú nội bộ duyệt hồ sơ tuyệt mật',
            'Lý do từ chối cũ không được lộ',
            'Ghi chú kiểm duyệt nội bộ của admin',
            'secret-cloud-pub-id-999',
        ] as $secretValue) {
            $this->assertStringNotContainsString($secretValue, $rawContent);
        }
    }

    /**
     * BR05: Mọi trạng thái không phải open đều trả cùng 404 JSON tiếng Việt thống nhất,
     * kể cả khi không gửi header Accept: application/json.
     */
    #[DataProvider('nonOpenStatusProvider')]
    public function test_public_detail_returns_uniform_404_for_non_open_statuses(string $status): void
    {
        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('farmer-nonopen-'.$status.'@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, [
            'status' => $status,
        ]);

        $this->get(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$listingId)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => self::NOT_FOUND_MESSAGE]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonOpenStatusProvider(): array
    {
        return [
            'draft' => ['draft'],
            'pending_review' => ['pending_review'],
            'sold_out' => ['sold_out'],
            'rejected' => ['rejected'],
            'hidden' => ['hidden'],
            'closed' => ['closed'],
        ];
    }

    /**
     * Tin open đã xóa mềm, tin open thuộc farm đã xóa mềm và ID không tồn tại đều trả cùng 404 JSON tiếng Việt.
     */
    public function test_public_detail_returns_uniform_404_for_soft_deleted_listing_soft_deleted_farm_and_missing_id(): void
    {
        $catalog = $this->seedCatalog();
        [, $activeFarm] = $this->createFarmerWithFarm('farmer-detail-active@example.test', $catalog['area1']);
        [, $deletedFarm] = $this->createFarmerWithFarm('farmer-detail-deleted@example.test', $catalog['area1']);
        DB::table('farms')->where('id', $deletedFarm->id)->update(['deleted_at' => now()]);

        $softDeletedListingId = $this->insertListing($activeFarm->id, $catalog, [
            'status' => 'open',
            'deleted_at' => now(),
        ]);

        $listingOfDeletedFarmId = $this->insertListing($deletedFarm->id, $catalog, [
            'status' => 'open',
        ]);

        foreach ([$softDeletedListingId, $listingOfDeletedFarmId, 999999] as $id) {
            $this->get(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$id)
                ->assertNotFound()
                ->assertHeader('Content-Type', 'application/json')
                ->assertExactJson(['message' => self::NOT_FOUND_MESSAGE]);
        }
    }

    /**
     * ID không phải số nguyên dương (abc, 0, -1, 1.5, 12abc) trả 404 JSON tiếng Việt thống nhất,
     * kể cả khi không gửi header Accept: application/json.
     */
    #[DataProvider('invalidIdProvider')]
    public function test_public_detail_returns_uniform_404_for_invalid_id_parameters_without_accept_header(string $invalidId): void
    {
        $this->get(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$invalidId)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => self::NOT_FOUND_MESSAGE]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidIdProvider(): array
    {
        return [
            'alphabetic string' => ['abc'],
            'zero' => ['0'],
            'negative integer' => ['-1'],
            'decimal number' => ['1.5'],
            'alphanumeric mix' => ['12abc'],
        ];
    }

    /**
     * Chống N+1: bật Model::preventLazyLoading() và kiểm chứng số lượng truy vấn SQL
     * không tăng khi số lượng ảnh tăng từ 1 lên 6.
     */
    public function test_public_detail_prevents_lazy_loading_and_keeps_query_count_constant_regardless_of_image_count(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [, $farm] = $this->createFarmerWithFarm('farmer-detail-nplus1@example.test', $catalog['area1']);

        $oneImageListingId = $this->insertListing($farm->id, $catalog, ['status' => 'open']);
        $this->insertImage($oneImageListingId, 0, true);

        $sixImagesListingId = $this->insertListing($farm->id, $catalog, ['status' => 'open']);
        for ($i = 0; $i < 6; $i++) {
            $this->insertImage($sixImagesListingId, $i, $i === 0);
        }

        Model::preventLazyLoading(true);
        try {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$oneImageListingId)->assertOk();
            $queriesForOneImage = count(DB::getQueryLog());

            DB::flushQueryLog();
            $this->getJson(self::PUBLIC_LISTINGS_ENDPOINT.'/'.$sixImagesListingId)->assertOk();
            $queriesForSixImages = count(DB::getQueryLog());
            DB::disableQueryLog();
        } finally {
            Model::preventLazyLoading(false);
        }

        $this->assertSame($queriesForOneImage, $queriesForSixImages);
        $this->assertLessThanOrEqual(7, $queriesForSixImages);
    }

    /**
     * @param  array<mixed>  $payload
     * @param  list<string>  $forbiddenKeys
     */
    private function assertNoForbiddenKeysRecursively(array $payload, array $forbiddenKeys, string $path = 'data'): void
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
        $relativePath = 'supply-images/'.$listingId.'/'.uniqid('pub-detail-', true).'.png';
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
    private function createFarmerWithFarm(string $email, int $areaId, array $farmOverrides = []): array
    {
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
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->verified_at = now();
        $farm->save();

        return [$farmer, $farm];
    }
}
