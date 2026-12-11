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
use App\Models\SupplyListing;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class SupplyImageApiTest extends TestCase
{
    use RefreshDatabase;

    private const LISTINGS_ENDPOINT = '/api/v1/farmer/supply-listings';

    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8b8AAAAASUVORK5CYII=';

    private const VALID_JPG_BASE64 = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';

    private const VALID_WEBP_BASE64 = 'UklGRh4AAABXRUJQVlA4TBEAAAAvAAAAAAfQ//73v/+BiOh/AAA=';

    private const VALID_PDF_CONTENT = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private const SVG_CONTENT = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

    /**
     * FR16, NFR04, NFR05, ADR-0003:
     * Upload JPG/PNG/WEBP hợp lệ lưu trên disk public bằng tên UUID, DB lưu đường dẫn tương đối,
     * JSON trả URL công khai & ẩn cloudinary_public_id, ảnh đầu tự làm bìa, sort_order tăng nối tiếp.
     */
    public function test_farmer_can_upload_jpg_png_and_webp_images_with_uuid_relative_path_public_url_and_auto_cover(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-upload@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'draft']);
        $token = $this->issueToken($farmer);

        $response = $this->withToken($token)->post($this->imagesEndpoint($listingId), [
            'images' => [
                $this->validJpgFile('../anh_tom_1.jpg'),
                $this->validPngFile('anh_tom_2.png'),
                $this->validWebpFile('anh_tom_3.webp'),
            ],
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'listing_id', 'url', 'sort_order', 'is_cover', 'created_at'],
                ],
                'meta' => ['total_images', 'listing_status'],
                'message',
            ])
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total_images', 3)
            ->assertJsonPath('meta.listing_status', 'draft')
            ->assertJsonMissingPath('data.0.cloudinary_public_id')
            ->assertJsonPath('data.0.listing_id', $listingId)
            ->assertJsonPath('data.0.sort_order', 0)
            ->assertJsonPath('data.0.is_cover', true)
            ->assertJsonPath('data.1.sort_order', 1)
            ->assertJsonPath('data.1.is_cover', false)
            ->assertJsonPath('data.2.sort_order', 2)
            ->assertJsonPath('data.2.is_cover', false);

        $rows = DB::table('supply_images')
            ->where('listing_id', $listingId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $rows);
        $expectedExtensions = ['jpg', 'png', 'webp'];

        foreach ($rows as $idx => $row) {
            $relativePath = (string) $row->url;
            $this->assertMatchesRegularExpression(
                '#^supply-images/'.$listingId.'/[0-9a-f-]{36}\.'.$expectedExtensions[$idx].'$#',
                $relativePath
            );
            $this->assertStringNotContainsString('anh_tom', $relativePath);
            $this->assertStringNotContainsString('..', $relativePath);
            $this->assertNull($row->cloudinary_public_id);
            $this->assertTrue(Storage::disk('public')->exists($relativePath));
            $this->assertSame(
                Storage::disk('public')->url($relativePath),
                $response->json('data.'.$idx.'.url')
            );
        }

        $this->assertSame([], Storage::disk('private')->allFiles());

        // Đợt upload thứ 2: tiếp nối sort_order, không ghi đè ảnh bìa hiện tại
        $second = $this->withToken($token)->post($this->imagesEndpoint($listingId), [
            'images' => [$this->validPngFile('anh_them.png')],
        ]);

        $second->assertCreated()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sort_order', 3)
            ->assertJsonPath('data.0.is_cover', false)
            ->assertJsonPath('meta.total_images', 4)
            ->assertJsonPath('meta.listing_status', 'draft');

        $this->assertSame(1, DB::table('supply_images')->where('listing_id', $listingId)->where('is_cover', 1)->count());
    }

    /**
     * @param  callable(): array<string, mixed>  $payloadFactory
     */
    #[DataProvider('invalidUploadPayloadProvider')]
    public function test_upload_rejects_invalid_spoofed_oversized_and_empty_files_with_422_without_accept_header(
        callable $payloadFactory,
    ): void {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-invalid@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'draft']);
        $token = $this->issueToken($farmer);

        $response = $this->withToken($token)->post($this->imagesEndpoint($listingId), $payloadFactory());

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors']);

        $errorKeys = array_keys((array) $response->json('errors'));
        $matched = false;
        foreach ($errorKeys as $key) {
            if ($key === 'images' || str_starts_with($key, 'images.')) {
                $matched = true;
                break;
            }
        }

        $this->assertTrue($matched, 'Expected images validation error, got: '.implode(', ', $errorKeys));
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, DB::table('supply_images')->where('listing_id', $listingId)->count());
    }

    /**
     * @return array<string, array{0: callable(): array<string, mixed>}>
     */
    public static function invalidUploadPayloadProvider(): array
    {
        return [
            'empty images array' => [static fn (): array => ['images' => []]],
            'missing images key' => [static fn (): array => []],
            'svg file' => [static fn (): array => [
                'images' => [UploadedFile::fake()->createWithContent('icon.svg', self::SVG_CONTENT)],
            ]],
            'svg disguised as jpg' => [static fn (): array => [
                'images' => [UploadedFile::fake()->createWithContent('fake.jpg', self::SVG_CONTENT)],
            ]],
            'pdf disguised as png' => [static fn (): array => [
                'images' => [UploadedFile::fake()->createWithContent('fake.png', self::VALID_PDF_CONTENT)],
            ]],
            'php script disguised as webp' => [static fn (): array => [
                'images' => [UploadedFile::fake()->createWithContent('shell.webp', '<?php echo "hack"; ?>')],
            ]],
            'plain text disguised as jpg' => [static fn (): array => [
                'images' => [UploadedFile::fake()->createWithContent('notes.jpg', 'plain text content')],
            ]],
            'oversized image over 5mb' => [static fn (): array => [
                'images' => [
                    UploadedFile::fake()->createWithContent(
                        'big.png',
                        (string) base64_decode(self::VALID_PNG_BASE64, true).str_repeat("\0", 5 * 1024 * 1024 + 1024)
                    ),
                ],
            ]],
            'more than 8 files in one request' => [static function (): array {
                $files = [];
                $png = (string) base64_decode(self::VALID_PNG_BASE64, true);
                for ($i = 1; $i <= 9; $i++) {
                    $files[] = UploadedFile::fake()->createWithContent('img_'.$i.'.png', $png);
                }

                return ['images' => $files];
            }],
        ];
    }

    public function test_upload_rejects_exceeding_8_total_images_atomically_without_partial_save(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-max8@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'draft']);
        $token = $this->issueToken($farmer);

        for ($i = 0; $i < 6; $i++) {
            $this->insertImage($listingId, $i, $i === 0);
        }

        // Hiện có 6 ảnh + gửi 3 ảnh = 9 > 8 -> từ chối 422 toàn bộ, không lưu một phần
        $this->withToken($token)
            ->post($this->imagesEndpoint($listingId), [
                'images' => [
                    $this->validPngFile('a.png'),
                    $this->validPngFile('b.png'),
                    $this->validPngFile('c.png'),
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['images']]);

        $this->assertSame(6, DB::table('supply_images')->where('listing_id', $listingId)->count());
        $this->assertCount(6, Storage::disk('public')->allFiles());

        // Gửi đúng 2 ảnh để đạt tổng 8 -> 201 thành công
        $this->withToken($token)
            ->post($this->imagesEndpoint($listingId), [
                'images' => [
                    $this->validPngFile('d.png'),
                    $this->validJpgFile('e.jpg'),
                ],
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total_images', 8);

        $this->assertSame(8, DB::table('supply_images')->where('listing_id', $listingId)->count());
    }

    public function test_upload_cleans_up_written_files_on_public_disk_when_db_transaction_fails(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-cleanup@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'draft']);
        $token = $this->issueToken($farmer);

        $insertCount = 0;
        Event::listen(
            'eloquent.creating: App\\Models\\SupplyImage',
            static function () use (&$insertCount): void {
                $insertCount++;
                if ($insertCount >= 2) {
                    throw new RuntimeException('Simulated DB failure on second supply image');
                }
            }
        );

        $this->withToken($token)
            ->post($this->imagesEndpoint($listingId), [
                'images' => [
                    $this->validPngFile('first.png'),
                    $this->validJpgFile('second.jpg'),
                ],
            ])
            ->assertStatus(500);

        $this->assertSame(0, DB::table('supply_images')->where('listing_id', $listingId)->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_supply_image_upload_rate_limit_returns_429_json(): void
    {
        Storage::fake('public');
        config(['uploads.supply_images.rate_limit_max_attempts' => 2]);

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-ratelimit@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'draft']);
        $token = $this->issueToken($farmer);

        for ($i = 0; $i < 2; $i++) {
            $this->withToken($token)
                ->post($this->imagesEndpoint($listingId), ['images' => []])
                ->assertUnprocessable();
        }

        $this->withToken($token)
            ->post($this->imagesEndpoint($listingId), ['images' => []])
            ->assertStatus(429)
            ->assertJsonStructure(['message']);
    }

    public function test_patch_updates_sort_order_and_switches_cover_preserving_single_cover_invariant(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-patch@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'draft']);
        $token = $this->issueToken($farmer);

        $img1 = $this->insertImage($listingId, 0, true);
        $img2 = $this->insertImage($listingId, 1, false);
        $img3 = $this->insertImage($listingId, 2, false);

        $this->withToken($token)
            ->patchJson($this->imageEndpoint($listingId, $img3), [
                'is_cover' => true,
                'sort_order' => 0,
            ])
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['id', 'listing_id', 'url', 'sort_order', 'is_cover', 'created_at'],
                'meta' => ['listing_status'],
                'message',
            ])
            ->assertJsonPath('data.id', $img3)
            ->assertJsonPath('data.is_cover', true)
            ->assertJsonPath('data.sort_order', 0)
            ->assertJsonPath('meta.listing_status', 'draft');

        $this->assertSame(0, (int) DB::table('supply_images')->where('id', $img1)->value('is_cover'));
        $this->assertSame(0, (int) DB::table('supply_images')->where('id', $img2)->value('is_cover'));
        $this->assertSame(1, (int) DB::table('supply_images')->where('id', $img3)->value('is_cover'));

        $this->withToken($token)
            ->patchJson($this->imageEndpoint($listingId, $img2), ['sort_order' => 5])
            ->assertOk()
            ->assertJsonPath('data.sort_order', 5)
            ->assertJsonPath('data.is_cover', false);

        $this->assertSame(1, DB::table('supply_images')->where('listing_id', $listingId)->where('is_cover', 1)->count());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPatchPayloadProvider')]
    public function test_patch_rejects_unsetting_cover_empty_body_locked_fields_and_invalid_values_with_422(
        array $payload,
    ): void {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-badpatch@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'draft']);
        $coverId = $this->insertImage($listingId, 0, true);
        $token = $this->issueToken($farmer);

        $this->withToken($token)
            ->patch($this->imageEndpoint($listingId, $coverId), $payload)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors']);

        $this->assertSame(1, (int) DB::table('supply_images')->where('id', $coverId)->value('is_cover'));
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function invalidPatchPayloadProvider(): array
    {
        return [
            'unset current cover' => [['is_cover' => false]],
            'empty body' => [[]],
            'only locked fields' => [['listing_id' => 99, 'url' => 'hack.jpg', 'cloudinary_public_id' => 'abc']],
            'negative sort_order' => [['sort_order' => -1]],
            'sort_order exceeds smallint max' => [['sort_order' => 40000]],
            'non-boolean is_cover' => [['is_cover' => 'yes']],
        ];
    }

    public function test_delete_cover_elects_next_image_by_sort_order_then_id_removes_file_and_allows_deleting_last_image(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-delete@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'draft']);
        $token = $this->issueToken($farmer);

        $img1 = $this->insertImage($listingId, 0, true, 'cover.jpg');
        $img2 = $this->insertImage($listingId, 2, false, 'sort2.jpg');
        $img3 = $this->insertImage($listingId, 1, false, 'sort1-first.jpg');
        $img4 = $this->insertImage($listingId, 1, false, 'sort1-second.jpg');

        $path1 = (string) DB::table('supply_images')->where('id', $img1)->value('url');
        $path3 = (string) DB::table('supply_images')->where('id', $img3)->value('url');

        // Xóa ảnh bìa img1 -> bầu img3 (sort_order nhỏ nhất = 1, id nhỏ hơn img4)
        $this->withToken($token)
            ->deleteJson($this->imageEndpoint($listingId, $img1))
            ->assertNoContent();

        $this->assertFalse(Storage::disk('public')->exists($path1));
        $this->assertTrue(Storage::disk('public')->exists($path3));
        $this->assertSame(0, DB::table('supply_images')->where('id', $img1)->count());
        $this->assertSame(1, (int) DB::table('supply_images')->where('id', $img3)->value('is_cover'));
        $this->assertSame(0, (int) DB::table('supply_images')->where('id', $img2)->value('is_cover'));
        $this->assertSame(0, (int) DB::table('supply_images')->where('id', $img4)->value('is_cover'));

        // Xóa img3 -> bầu img4 (sort_order = 1)
        $this->withToken($token)->deleteJson($this->imageEndpoint($listingId, $img3))->assertNoContent();
        $this->assertSame(1, (int) DB::table('supply_images')->where('id', $img4)->value('is_cover'));

        // Xóa img4 và ảnh cuối cùng img2
        $this->withToken($token)->deleteJson($this->imageEndpoint($listingId, $img4))->assertNoContent();
        $this->withToken($token)->deleteJson($this->imageEndpoint($listingId, $img2))->assertNoContent();

        $this->assertSame(0, DB::table('supply_images')->where('listing_id', $listingId)->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_delete_preserves_physical_file_and_db_row_when_transaction_rolls_back(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-del-rb@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'open']);
        $imageId = $this->insertImage($listingId, 0, true, 'keep-me.jpg');
        $path = (string) DB::table('supply_images')->where('id', $imageId)->value('url');
        $token = $this->issueToken($farmer);

        Event::listen(
            'eloquent.updating: '.SupplyListing::class,
            static function (): void {
                throw new RuntimeException('Simulated DB rollback during image delete');
            }
        );

        $this->withToken($token)
            ->deleteJson($this->imageEndpoint($listingId, $imageId))
            ->assertStatus(500);

        $this->assertSame(1, DB::table('supply_images')->where('id', $imageId)->count());
        $this->assertSame('open', DB::table('supply_listings')->where('id', $listingId)->value('status'));
        $this->assertTrue(Storage::disk('public')->exists($path));
    }

    /**
     * ADR-0004 (S2-Q3): Upload/sửa thực sự/xóa ảnh trên tin open/sold_out chuyển về pending_review;
     * gửi giá trị giống hệt giữ nguyên trạng thái; không ghi audit_logs.
     */
    public function test_image_mutations_on_open_and_sold_out_trigger_pending_review_only_on_real_change_without_audits(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-mod@example.test', $catalog['area1']);
        $token = $this->issueToken($farmer);

        // 1. Upload trên open -> pending_review
        $openForUpload = $this->insertListing($farm->id, $catalog, ['status' => 'open']);
        $this->withToken($token)
            ->post($this->imagesEndpoint($openForUpload), ['images' => [$this->validPngFile('u1.png')]])
            ->assertCreated()
            ->assertJsonPath('meta.listing_status', 'pending_review');
        $this->assertSame('pending_review', DB::table('supply_listings')->where('id', $openForUpload)->value('status'));

        // 2. Upload trên sold_out -> pending_review
        $soldOutForUpload = $this->insertListing($farm->id, $catalog, ['status' => 'sold_out', 'available_quantity_kg' => '0.000']);
        $this->withToken($token)
            ->post($this->imagesEndpoint($soldOutForUpload), ['images' => [$this->validJpgFile('u2.jpg')]])
            ->assertCreated()
            ->assertJsonPath('meta.listing_status', 'pending_review');
        $this->assertSame('pending_review', DB::table('supply_listings')->where('id', $soldOutForUpload)->value('status'));

        // 3. PATCH no-op trên open -> giữ nguyên open; PATCH đổi thật -> pending_review
        $openForPatch = $this->insertListing($farm->id, $catalog, ['status' => 'open']);
        $coverImg = $this->insertImage($openForPatch, 0, true);
        $secondImg = $this->insertImage($openForPatch, 1, false);

        $this->withToken($token)
            ->patchJson($this->imageEndpoint($openForPatch, $coverImg), ['is_cover' => true, 'sort_order' => 0])
            ->assertOk()
            ->assertJsonPath('meta.listing_status', 'open');
        $this->assertSame('open', DB::table('supply_listings')->where('id', $openForPatch)->value('status'));

        $this->withToken($token)
            ->patchJson($this->imageEndpoint($openForPatch, $secondImg), ['sort_order' => 3])
            ->assertOk()
            ->assertJsonPath('meta.listing_status', 'pending_review');
        $this->assertSame('pending_review', DB::table('supply_listings')->where('id', $openForPatch)->value('status'));

        // 4. PATCH đổi bìa thật trên sold_out -> pending_review
        $soldOutForPatch = $this->insertListing($farm->id, $catalog, ['status' => 'sold_out', 'available_quantity_kg' => '0.000']);
        $this->insertImage($soldOutForPatch, 0, true);
        $otherImg = $this->insertImage($soldOutForPatch, 1, false);

        $this->withToken($token)
            ->patchJson($this->imageEndpoint($soldOutForPatch, $otherImg), ['is_cover' => true])
            ->assertOk()
            ->assertJsonPath('meta.listing_status', 'pending_review');
        $this->assertSame('pending_review', DB::table('supply_listings')->where('id', $soldOutForPatch)->value('status'));

        // 5. DELETE trên open và sold_out -> pending_review
        $openForDel = $this->insertListing($farm->id, $catalog, ['status' => 'open']);
        $delImg1 = $this->insertImage($openForDel, 0, true);
        $this->withToken($token)->deleteJson($this->imageEndpoint($openForDel, $delImg1))->assertNoContent();
        $this->assertSame('pending_review', DB::table('supply_listings')->where('id', $openForDel)->value('status'));

        $soldOutForDel = $this->insertListing($farm->id, $catalog, ['status' => 'sold_out', 'available_quantity_kg' => '0.000']);
        $delImg2 = $this->insertImage($soldOutForDel, 0, true);
        $this->withToken($token)->deleteJson($this->imageEndpoint($soldOutForDel, $delImg2))->assertNoContent();
        $this->assertSame('pending_review', DB::table('supply_listings')->where('id', $soldOutForDel)->value('status'));

        // Xác nhận không ghi audit_logs cho thao tác ảnh
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    #[DataProvider('nonEditableListingStatusProvider')]
    public function test_image_endpoints_return_409_for_non_editable_listing_statuses(string $status): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-409-'.$status.'@example.test', $catalog['area1']);
        $listingId = $this->insertListing($farm->id, $catalog, ['status' => $status]);
        $imageId = $this->insertImage($listingId, 0, true);
        $token = $this->issueToken($farmer);

        $this->withToken($token)
            ->post($this->imagesEndpoint($listingId), ['images' => [$this->validPngFile('x.png')]])
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->withToken($token)
            ->patchJson($this->imageEndpoint($listingId, $imageId), ['sort_order' => 2])
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->withToken($token)
            ->deleteJson($this->imageEndpoint($listingId, $imageId))
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertSame(1, DB::table('supply_images')->where('listing_id', $listingId)->count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonEditableListingStatusProvider(): array
    {
        return [
            'pending_review' => ['pending_review'],
            'closed' => ['closed'],
            'hidden' => ['hidden'],
        ];
    }

    public function test_auth_role_inactive_idor_and_cross_listing_image_guards_protect_all_three_endpoints(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmerA, $farmA] = $this->createFarmerWithFarm('simg-sec-a@example.test', $catalog['area1']);
        [$farmerB] = $this->createFarmerWithFarm('simg-sec-b@example.test', $catalog['area1']);

        $listingA1 = $this->insertListing($farmA->id, $catalog, ['status' => 'draft']);
        $listingA2 = $this->insertListing($farmA->id, $catalog, ['status' => 'draft']);
        $imgA1 = $this->insertImage($listingA1, 0, true);
        $imgA2 = $this->insertImage($listingA2, 0, true);

        // Guest without Accept -> 401 JSON
        $this->post($this->imagesEndpoint($listingA1))->assertUnauthorized()->assertJsonStructure(['message']);
        $this->patch($this->imageEndpoint($listingA1, $imgA1))->assertUnauthorized()->assertJsonStructure(['message']);
        $this->delete($this->imageEndpoint($listingA1, $imgA1))->assertUnauthorized()->assertJsonStructure(['message']);

        // Farmer B IDOR -> 403 on all 3 endpoints
        $tokenB = $this->issueToken($farmerB);
        Auth::forgetGuards();
        $this->withToken($tokenB)
            ->post($this->imagesEndpoint($listingA1), ['images' => [$this->validPngFile('idor.png')]])
            ->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenB)
            ->patchJson($this->imageEndpoint($listingA1, $imgA1), ['sort_order' => 9])
            ->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenB)
            ->deleteJson($this->imageEndpoint($listingA1, $imgA1))
            ->assertForbidden();

        // Same Farmer A passing image from listingA2 under listingA1 URL -> 404
        $tokenA = $this->issueToken($farmerA);
        Auth::forgetGuards();
        $this->withToken($tokenA)
            ->patchJson($this->imageEndpoint($listingA1, $imgA2), ['sort_order' => 4])
            ->assertNotFound()
            ->assertJsonStructure(['message']);
        Auth::forgetGuards();
        $this->withToken($tokenA)
            ->deleteJson($this->imageEndpoint($listingA1, $imgA2))
            ->assertNotFound()
            ->assertJsonStructure(['message']);

        // Non-farmer roles -> 403 on all 3 endpoints
        foreach ([RoleCode::Trader, RoleCode::Customer, RoleCode::Admin] as $role) {
            $otherUser = $this->createUser($role, strtolower($role->value).'-simg@example.test');
            $otherToken = $this->issueToken($otherUser);

            Auth::forgetGuards();
            $this->withToken($otherToken)->post($this->imagesEndpoint($listingA1))->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($otherToken)->patchJson($this->imageEndpoint($listingA1, $imgA1), ['sort_order' => 1])->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($otherToken)->deleteJson($this->imageEndpoint($listingA1, $imgA1))->assertForbidden();
        }

        // Locked farmer -> 403
        $farmerA->status = UserStatus::Locked;
        $farmerA->save();
        Auth::forgetGuards();
        $this->withToken($tokenA)->post($this->imagesEndpoint($listingA1))->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenA)->patchJson($this->imageEndpoint($listingA1, $imgA1), ['sort_order' => 1])->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($tokenA)->deleteJson($this->imageEndpoint($listingA1, $imgA1))->assertForbidden();

        $this->assertSame(1, DB::table('supply_images')->where('id', $imgA1)->count());
        $this->assertSame(1, DB::table('supply_images')->where('id', $imgA2)->count());
    }

    public function test_supply_listing_index_and_show_embed_ordered_images_without_n_plus_one_or_raft_coordinates(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        [$farmer, $farm] = $this->createFarmerWithFarm('simg-resource@example.test', $catalog['area1']);
        $raft = $this->createRaft($farm, $catalog['area2'], 'BE-IMG-01', 13.4512345, 109.2234567);
        $token = $this->issueToken($farmer);

        $listingWithImages = $this->insertListing($farm->id, $catalog, [
            'raft_id' => $raft->id,
            'area_id' => $catalog['area2'],
            'created_at' => now()->subHour(),
        ]);
        $listingNoImages = $this->insertListing($farm->id, $catalog, [
            'raft_id' => null,
            'area_id' => $catalog['area1'],
            'created_at' => now()->subHours(2),
        ]);

        $imgSort2 = $this->insertImage($listingWithImages, 2, false, 's2.jpg');
        $imgSort0A = $this->insertImage($listingWithImages, 0, true, 's0a.jpg');
        $imgSort0B = $this->insertImage($listingWithImages, 0, false, 's0b.jpg');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $listResponse = $this->withToken($token)
            ->getJson(self::LISTINGS_ENDPOINT)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonCount(3, 'data.0.images')
            ->assertJsonCount(0, 'data.1.images')
            ->assertJsonPath('data.0.id', $listingWithImages)
            ->assertJsonPath('data.1.id', $listingNoImages)
            ->assertJsonMissingPath('data.0.images.0.cloudinary_public_id')
            ->assertJsonMissingPath('data.0.raft.latitude')
            ->assertJsonMissingPath('data.0.raft.longitude')
            ->assertJsonMissingPath('data.0.raft.location_visibility')
            ->assertJsonMissingPath('data.0.raft.note');

        $listQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(
            [$imgSort0A, $imgSort0B, $imgSort2],
            array_column((array) $listResponse->json('data.0.images'), 'id')
        );

        $imageQueriesInList = count(array_filter(
            $listQueries,
            static fn (array $q): bool => str_contains(strtolower($q['query']), 'from `supply_images`')
        ));
        $this->assertLessThanOrEqual(1, $imageQueriesInList, 'N+1 detected for supply_images in listing index');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $showResponse = $this->withToken($token)
            ->getJson(self::LISTINGS_ENDPOINT.'/'.$listingWithImages)
            ->assertOk()
            ->assertJsonCount(3, 'data.images')
            ->assertJsonMissingPath('data.images.0.cloudinary_public_id')
            ->assertJsonMissingPath('data.raft.latitude')
            ->assertJsonMissingPath('data.raft.longitude');

        $showQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(
            [$imgSort0A, $imgSort0B, $imgSort2],
            array_column((array) $showResponse->json('data.images'), 'id')
        );

        $imageQueriesInShow = count(array_filter(
            $showQueries,
            static fn (array $q): bool => str_contains(strtolower($q['query']), 'from `supply_images`')
        ));
        $this->assertLessThanOrEqual(1, $imageQueriesInShow, 'N+1 detected for supply_images in listing show');
    }

    private function imagesEndpoint(int $listingId): string
    {
        return self::LISTINGS_ENDPOINT.'/'.$listingId.'/images';
    }

    private function imageEndpoint(int $listingId, int $imageId): string
    {
        return self::LISTINGS_ENDPOINT.'/'.$listingId.'/images/'.$imageId;
    }

    private function validPngFile(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            (string) base64_decode(self::VALID_PNG_BASE64, true)
        );
    }

    private function validJpgFile(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            (string) base64_decode(self::VALID_JPG_BASE64, true)
        );
    }

    private function validWebpFile(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            (string) base64_decode(self::VALID_WEBP_BASE64, true)
        );
    }

    private function insertImage(
        int $listingId,
        int $sortOrder = 0,
        bool $isCover = false,
        ?string $fileName = null,
    ): int {
        $relativePath = 'supply-images/'.$listingId.'/'.($fileName ?? uniqid('img-', true).'.png');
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

    /**
     * @return array{area1: int, area2: int, species1: int, size1: int}
     */
    private function seedCatalog(): array
    {
        $this->seed(CatalogSeeder::class);

        return [
            'area1' => (int) Area::query()->where('code', 'PHUONG_XUAN_DAI')->value('id'),
            'area2' => (int) Area::query()->where('code', 'PHUONG_SONG_CAU')->value('id'),
            'species1' => (int) LobsterSpecies::query()->where('code', 'TOM_HUM_XANH')->value('id'),
            'size1' => (int) SizeGrade::query()->where('code', 'G300_399')->value('id'),
        ];
    }

    /**
     * @param  array{area1: int, area2: int, species1: int, size1: int}  $catalog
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
            'title' => 'Tôm hùm mẫu kiểm thử ảnh',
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
        ?float $lat = null,
        ?float $lng = null,
    ): Raft {
        $raft = new Raft([
            'code' => $code,
            'name' => 'Bè '.$code,
            'area_id' => $areaId,
            'latitude' => $lat,
            'longitude' => $lng,
            'note' => 'Ghi chú riêng tư',
        ]);
        $raft->farm_id = $farm->id;
        $raft->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft->status = RaftStatus::Active;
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
            'full_name' => 'Supply Image Test '.$roleCode->value,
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
