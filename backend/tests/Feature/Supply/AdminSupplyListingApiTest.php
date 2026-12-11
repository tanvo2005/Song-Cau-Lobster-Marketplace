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
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class AdminSupplyListingApiTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_LISTINGS_ENDPOINT = '/api/v1/admin/supply-listings';

    private const FARMER_LISTINGS_ENDPOINT = '/api/v1/farmer/supply-listings';

    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8b8AAAAASUVORK5CYII=';

    /**
     * US24, FR18, FR49: Mặc định lọc pending_review, xếp FIFO updated_at ASC, id ASC,
     * không trả tin xóa mềm, không tải reviews ở index, không lộ tọa độ bè, không N+1.
     */
    public function test_admin_list_defaults_to_pending_review_fifo_without_reviews_and_prevents_n_plus_one(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        $admin = $this->createUser(RoleCode::Admin, 'admin-slist-queue@example.test');
        $adminToken = $this->issueToken($admin);

        [, $farm1] = $this->createFarmerWithFarm('farmer-q1@example.test', $catalog['area1']);
        [, $farm2] = $this->createFarmerWithFarm('farmer-q2@example.test', $catalog['area2']);
        $raft1 = $this->createRaft($farm1, $catalog['area1'], 'BE-Q1', 13.4512345, 109.2234567);

        $newerPending = $this->insertListing($farm2->id, $catalog, [
            'area_id' => $catalog['area2'],
            'status' => 'pending_review',
            'created_at' => now()->subHours(5),
            'updated_at' => now()->subHour(),
        ]);
        $olderPending = $this->insertListing($farm1->id, $catalog, [
            'raft_id' => $raft1->id,
            'area_id' => $catalog['area1'],
            'status' => 'pending_review',
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(4),
        ]);
        $this->insertListing($farm1->id, $catalog, [
            'status' => 'pending_review',
            'deleted_at' => now(),
        ]);
        $this->insertListing($farm1->id, $catalog, ['status' => 'open']);
        $this->insertListing($farm1->id, $catalog, ['status' => 'draft']);

        $this->insertImage($olderPending, 0, true);
        $this->insertImage($newerPending, 0, true);
        $this->insertReview($olderPending, $admin->id, 'reject', 'Lý do lần trước');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->withToken($adminToken)
            ->getJson(self::ADMIN_LISTINGS_ENDPOINT)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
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
                        'farm' => [
                            'id',
                            'name',
                            'representative_name',
                            'phone',
                            'address',
                            'area_id',
                            'area' => ['id', 'code', 'name', 'level'],
                            'verification_status',
                        ],
                        'area' => ['id', 'code', 'name', 'level'],
                        'species' => ['id', 'code', 'name'],
                        'size_grade' => ['id', 'code', 'name', 'min_weight_g', 'max_weight_g'],
                        'raft',
                        'images' => [
                            '*' => ['id', 'listing_id', 'url', 'sort_order', 'is_cover', 'created_at'],
                        ],
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonMissingPath('data.0.reviews')
            ->assertJsonMissingPath('data.0.raft.latitude')
            ->assertJsonMissingPath('data.0.raft.longitude')
            ->assertJsonMissingPath('data.0.raft.location_visibility')
            ->assertJsonMissingPath('data.0.raft.note')
            ->assertJsonMissingPath('data.0.images.0.cloudinary_public_id')
            ->assertJsonMissingPath('data.0.deleted_at');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([$olderPending, $newerPending], array_column((array) $response->json('data'), 'id'));

        $reviewQueryCount = count(array_filter(
            $queries,
            static fn (array $q): bool => str_contains(strtolower($q['query']), 'from `listing_reviews`')
        ));
        $this->assertSame(0, $reviewQueryCount, 'Admin index must not load listing_reviews');

        foreach (['from `farms`', 'from `lobster_species`', 'from `size_grades`', 'from `rafts`', 'from `supply_images`'] as $needle) {
            $count = count(array_filter(
                $queries,
                static fn (array $q): bool => str_contains(strtolower($q['query']), $needle)
            ));
            $this->assertLessThanOrEqual(1, $count, sprintf('N+1 detected for [%s]', $needle));
        }
    }

    public function test_admin_list_supports_status_all_specific_status_filters_and_pagination(): void
    {
        $catalog = $this->seedCatalog();
        $admin = $this->createUser(RoleCode::Admin, 'admin-slist-filter@example.test');
        $adminToken = $this->issueToken($admin);

        [, $farm1] = $this->createFarmerWithFarm('farmer-f1@example.test', $catalog['area1']);
        [, $farm2] = $this->createFarmerWithFarm('farmer-f2@example.test', $catalog['area2']);

        $l1 = $this->insertListing($farm1->id, $catalog, [
            'species_id' => $catalog['species1'],
            'area_id' => $catalog['area1'],
            'status' => 'open',
            'created_at' => now()->subHours(4),
        ]);
        $l2 = $this->insertListing($farm1->id, $catalog, [
            'species_id' => $catalog['species2'],
            'area_id' => $catalog['area1'],
            'status' => 'open',
            'created_at' => now()->subHours(3),
        ]);
        $l3 = $this->insertListing($farm2->id, $catalog, [
            'species_id' => $catalog['species1'],
            'area_id' => $catalog['area2'],
            'status' => 'hidden',
            'created_at' => now()->subHours(2),
        ]);
        $l4 = $this->insertListing($farm2->id, $catalog, [
            'species_id' => $catalog['species2'],
            'area_id' => $catalog['area2'],
            'status' => 'rejected',
            'created_at' => now()->subHour(),
        ]);

        // status=all -> created_at DESC, id DESC
        $all = $this->withToken($adminToken)
            ->getJson(self::ADMIN_LISTINGS_ENDPOINT.'?status=all')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);
        $this->assertSame([$l4, $l3, $l2, $l1], array_column((array) $all->json('data'), 'id'));

        // Lọc trạng thái cụ thể khác pending_review -> created_at DESC, id DESC
        $openOnly = $this->withToken($adminToken)
            ->getJson(self::ADMIN_LISTINGS_ENDPOINT.'?status=open')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
        $this->assertSame([$l2, $l1], array_column((array) $openOnly->json('data'), 'id'));

        // Lọc farm_id, species_id, area_id
        $byFarm = $this->withToken($adminToken)
            ->getJson(self::ADMIN_LISTINGS_ENDPOINT.'?status=all&farm_id='.$farm2->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
        $this->assertSame([$l4, $l3], array_column((array) $byFarm->json('data'), 'id'));

        $bySpeciesAndArea = $this->withToken($adminToken)
            ->getJson(self::ADMIN_LISTINGS_ENDPOINT.'?status=all&species_id='.$catalog['species2'].'&area_id='.$catalog['area1'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->assertSame([$l2], array_column((array) $bySpeciesAndArea->json('data'), 'id'));

        // Phân trang per_page & page
        $pageTwo = $this->withToken($adminToken)
            ->getJson(self::ADMIN_LISTINGS_ENDPOINT.'?status=all&per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 2);
        $this->assertSame([$l2, $l1], array_column((array) $pageTwo->json('data'), 'id'));
    }

    #[DataProvider('invalidListQueryProvider')]
    public function test_admin_list_rejects_invalid_query_parameters_with_422_without_accept_header(
        string $query,
        string $errorField,
    ): void {
        $admin = $this->createUser(RoleCode::Admin, 'admin-bad-query@example.test');
        $adminToken = $this->issueToken($admin);

        $this->withToken($adminToken)
            ->get(self::ADMIN_LISTINGS_ENDPOINT.'?'.$query)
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
            'non-positive farm_id' => ['farm_id=0', 'farm_id'],
            'non-positive species_id' => ['species_id=0', 'species_id'],
            'non-positive area_id' => ['area_id=0', 'area_id'],
            'per_page below min' => ['per_page=0', 'per_page'],
            'per_page above max' => ['per_page=101', 'per_page'],
            'page below min' => ['page=0', 'page'],
        ];
    }

    public function test_admin_show_returns_full_listing_with_newest_first_reviews_hides_private_fields_and_404s_missing_or_deleted(): void
    {
        Storage::fake('public');

        $catalog = $this->seedCatalog();
        $admin1 = $this->createUser(RoleCode::Admin, 'admin-show-1@example.test');
        $admin2 = $this->createUser(RoleCode::Admin, 'admin-show-2@example.test');
        $adminToken = $this->issueToken($admin1);

        [, $farm] = $this->createFarmerWithFarm('farmer-show@example.test', $catalog['area1']);
        $raft = $this->createRaft($farm, $catalog['area1'], 'BE-SHOW', 13.4512345, 109.2234567);

        $listingId = $this->insertListing($farm->id, $catalog, [
            'raft_id' => $raft->id,
            'status' => 'open',
        ]);
        $deletedId = $this->insertListing($farm->id, $catalog, [
            'status' => 'draft',
            'deleted_at' => now(),
        ]);

        $this->insertImage($listingId, 0, true);
        $r1 = $this->insertReview($listingId, $admin1->id, 'reject', 'Thiếu ảnh bè', now()->subHours(3));
        $r2 = $this->insertReview($listingId, $admin2->id, 'approve', 'Đã bổ sung đầy đủ', now()->subHour());

        $show = $this->withToken($adminToken)
            ->getJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'farm',
                    'area',
                    'species',
                    'size_grade',
                    'raft',
                    'images',
                    'reviews' => [
                        '*' => [
                            'id',
                            'action',
                            'reason',
                            'admin' => ['id', 'full_name', 'email'],
                            'created_at',
                        ],
                    ],
                ],
            ])
            ->assertJsonPath('data.id', $listingId)
            ->assertJsonCount(2, 'data.reviews')
            ->assertJsonMissingPath('data.raft.latitude')
            ->assertJsonMissingPath('data.raft.longitude')
            ->assertJsonMissingPath('data.raft.location_visibility')
            ->assertJsonMissingPath('data.raft.note')
            ->assertJsonMissingPath('data.images.0.cloudinary_public_id')
            ->assertJsonMissingPath('data.deleted_at');

        $this->assertSame([$r2, $r1], array_column((array) $show->json('data.reviews'), 'id'));
        $this->assertSame($admin2->id, $show->json('data.reviews.0.admin.id'));

        $missing = $this->withToken($adminToken)
            ->get(self::ADMIN_LISTINGS_ENDPOINT.'/999999')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
        $this->assertStringNotContainsString('App\\Models', (string) $missing->json('message'));

        $this->withToken($adminToken)
            ->get(self::ADMIN_LISTINGS_ENDPOINT.'/'.$deletedId)
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    public function test_admin_approve_transitions_pending_review_to_open_when_available_positive_and_records_review_and_audit(): void
    {
        $catalog = $this->seedCatalog();
        $admin = $this->createUser(RoleCode::Admin, 'admin-approve-open@example.test');
        $adminToken = $this->issueToken($admin);
        [, $farm] = $this->createFarmerWithFarm('farmer-app-open@example.test', $catalog['area1']);

        // available_quantity_kg = 0.001 kiểm chứng so sánh chính xác bằng DecimalQuantity/bcmath
        $listingId = $this->insertListing($farm->id, $catalog, [
            'status' => 'pending_review',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '0.001',
            'rejected_reason' => 'Lý do từ chối cũ',
            'published_at' => null,
        ]);

        $response = $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/approve', [
                'reason' => '  Nội dung và ảnh hợp lệ  ',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.rejected_reason', null)
            ->assertJsonPath('data.available_quantity_kg', '0.001')
            ->assertJsonCount(1, 'data.reviews')
            ->assertJsonPath('data.reviews.0.action', 'approve')
            ->assertJsonPath('data.reviews.0.reason', 'Nội dung và ảnh hợp lệ')
            ->assertJsonStructure(['data', 'message']);

        $this->assertNotNull($response->json('data.published_at'));

        $review = DB::table('listing_reviews')->where('listing_id', $listingId)->first();
        $this->assertNotNull($review);
        $this->assertSame('approve', $review->action);
        $this->assertSame($admin->id, (int) $review->admin_id);
        $this->assertSame('Nội dung và ảnh hợp lệ', $review->reason);

        $audit = DB::table('audit_logs')
            ->where('action', AuditAction::ListingApprove->value)
            ->where('entity_id', $listingId)
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->id, (int) $audit->actor_user_id);
        $this->assertSame('supply_listing', $audit->entity_type);
        $oldValues = json_decode((string) $audit->old_values, true);
        $newValues = json_decode((string) $audit->new_values, true);
        $this->assertSame('pending_review', $oldValues['status'] ?? null);
        $this->assertSame('open', $newValues['status'] ?? null);

        // Duyệt không truyền reason (optional) -> reason = null
        $listing2 = $this->insertListing($farm->id, $catalog, ['status' => 'pending_review']);
        $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listing2.'/approve', ['reason' => '   '])
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.reviews.0.reason', null);
    }

    public function test_admin_approve_transitions_pending_review_to_sold_out_when_available_quantity_is_zero(): void
    {
        $catalog = $this->seedCatalog();
        $admin = $this->createUser(RoleCode::Admin, 'admin-approve-zero@example.test');
        $adminToken = $this->issueToken($admin);
        [, $farm] = $this->createFarmerWithFarm('farmer-app-zero@example.test', $catalog['area1']);

        $listingId = $this->insertListing($farm->id, $catalog, [
            'status' => 'pending_review',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '0.000',
            'rejected_reason' => 'Lý do cũ',
            'published_at' => null,
        ]);

        $response = $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'sold_out')
            ->assertJsonPath('data.rejected_reason', null)
            ->assertJsonPath('data.available_quantity_kg', '0.000');

        $this->assertNotNull($response->json('data.published_at'));

        $this->assertSame(1, DB::table('listing_reviews')->where('listing_id', $listingId)->where('action', 'approve')->count());

        $audit = DB::table('audit_logs')
            ->where('action', AuditAction::ListingApprove->value)
            ->where('entity_id', $listingId)
            ->first();
        $this->assertNotNull($audit);
        $newValues = json_decode((string) $audit->new_values, true);
        $this->assertSame('sold_out', $newValues['status'] ?? null);
    }

    public function test_admin_reject_requires_valid_reason_and_supports_farmer_resubmit_and_approve_lifecycle(): void
    {
        $catalog = $this->seedCatalog();
        $admin = $this->createUser(RoleCode::Admin, 'admin-reject@example.test');
        $adminToken = $this->issueToken($admin);
        [$farmer, $farm] = $this->createFarmerWithFarm('farmer-reject@example.test', $catalog['area1']);
        $farmerToken = $this->issueToken($farmer);

        $listingId = $this->insertListing($farm->id, $catalog, [
            'status' => 'pending_review',
            'available_quantity_kg' => '40.000',
        ]);

        // Thiếu / quá ngắn / quá dài -> 422 không cần Accept header, không ghi review/audit
        foreach ([
            [],
            ['reason' => '    '],
            ['reason' => '1234'],
            ['reason' => str_repeat('a', 501)],
        ] as $invalidPayload) {
            $this->withToken($adminToken)
                ->post(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/reject', $invalidPayload)
                ->assertUnprocessable()
                ->assertJsonStructure(['message', 'errors' => ['reason']]);
        }

        $this->assertSame(0, DB::table('listing_reviews')->count());
        $this->assertSame(0, DB::table('audit_logs')->count());

        // Từ chối hợp lệ -> rejected + lưu rejected_reason + listing_reviews + audit_logs
        $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/reject', [
                'reason' => '  Tiêu đề chưa nêu rõ cỡ tôm thực tế  ',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejected_reason', 'Tiêu đề chưa nêu rõ cỡ tôm thực tế')
            ->assertJsonPath('data.reviews.0.action', 'reject')
            ->assertJsonPath('data.reviews.0.reason', 'Tiêu đề chưa nêu rõ cỡ tôm thực tế');

        $this->assertSame(1, DB::table('listing_reviews')->where('listing_id', $listingId)->where('action', 'reject')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', AuditAction::ListingReject->value)->where('entity_id', $listingId)->count());

        // Hộ nuôi sửa lại & gửi duyệt -> Admin duyệt lại
        Auth::forgetGuards();
        $this->withToken($farmerToken)
            ->postJson(self::FARMER_LISTINGS_ENDPOINT.'/'.$listingId.'/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_review')
            ->assertJsonPath('data.rejected_reason', null);

        Auth::forgetGuards();
        $approved = $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonCount(2, 'data.reviews');

        $this->assertSame(['approve', 'reject'], array_column((array) $approved->json('data.reviews'), 'action'));
    }

    public function test_admin_hide_and_unhide_handle_open_and_sold_out_quantities_and_record_reviews_and_audits(): void
    {
        $catalog = $this->seedCatalog();
        $admin = $this->createUser(RoleCode::Admin, 'admin-hide@example.test');
        $adminToken = $this->issueToken($admin);
        [, $farm] = $this->createFarmerWithFarm('farmer-hide@example.test', $catalog['area1']);

        $openId = $this->insertListing($farm->id, $catalog, [
            'status' => 'open',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '50.000',
        ]);
        $soldOutId = $this->insertListing($farm->id, $catalog, [
            'status' => 'sold_out',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '0.000',
        ]);

        // Hide thiếu / sai reason -> 422 không cần Accept header
        foreach ([[], ['reason' => 'abc'], ['reason' => str_repeat('x', 501)]] as $invalidPayload) {
            $this->withToken($adminToken)
                ->post(self::ADMIN_LISTINGS_ENDPOINT.'/'.$openId.'/hide', $invalidPayload)
                ->assertUnprocessable()
                ->assertJsonStructure(['message', 'errors' => ['reason']]);
        }

        // Hide open -> hidden
        $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$openId.'/hide', ['reason' => '  Phát hiện thông tin sai lệch  '])
            ->assertOk()
            ->assertJsonPath('data.status', 'hidden')
            ->assertJsonPath('data.reviews.0.action', 'hide')
            ->assertJsonPath('data.reviews.0.reason', 'Phát hiện thông tin sai lệch');

        $this->assertSame(1, DB::table('listing_reviews')->where('listing_id', $openId)->where('action', 'hide')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', AuditAction::ListingHide->value)->where('entity_id', $openId)->count());

        // Unhide reason > 500 -> 422 không cần Accept header
        $this->withToken($adminToken)
            ->post(self::ADMIN_LISTINGS_ENDPOINT.'/'.$openId.'/unhide', ['reason' => str_repeat('z', 501)])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['reason']]);

        // Unhide hidden (available > 0) -> open
        $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$openId.'/unhide', ['reason' => 'Đã xác minh lại hợp lệ'])
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.reviews.0.action', 'unhide');

        $unhideOpenAudit = DB::table('audit_logs')
            ->where('action', AuditAction::ListingUnhide->value)
            ->where('entity_id', $openId)
            ->first();
        $this->assertNotNull($unhideOpenAudit);
        $this->assertSame('open', json_decode((string) $unhideOpenAudit->new_values, true)['status'] ?? null);

        // Hide sold_out -> hidden -> unhide (available = 0) -> sold_out
        $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$soldOutId.'/hide', ['reason' => 'Tạm ẩn để kiểm tra'])
            ->assertOk()
            ->assertJsonPath('data.status', 'hidden');

        $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$soldOutId.'/unhide')
            ->assertOk()
            ->assertJsonPath('data.status', 'sold_out');

        $unhideZeroAudit = DB::table('audit_logs')
            ->where('action', AuditAction::ListingUnhide->value)
            ->where('entity_id', $soldOutId)
            ->first();
        $this->assertNotNull($unhideZeroAudit);
        $this->assertSame('sold_out', json_decode((string) $unhideZeroAudit->new_values, true)['status'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidModerationTransitionProvider')]
    public function test_moderation_actions_return_409_for_invalid_status_without_creating_reviews_or_audits(
        string $currentStatus,
        string $action,
        array $payload,
    ): void {
        $catalog = $this->seedCatalog();
        $admin = $this->createUser(RoleCode::Admin, 'admin-409-'.$currentStatus.'-'.$action.'@example.test');
        $adminToken = $this->issueToken($admin);
        [, $farm] = $this->createFarmerWithFarm('farmer-409-'.$currentStatus.'-'.$action.'@example.test', $catalog['area1']);

        $listingId = $this->insertListing($farm->id, $catalog, ['status' => $currentStatus]);

        $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/'.$action, $payload)
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertSame($currentStatus, DB::table('supply_listings')->where('id', $listingId)->value('status'));
        $this->assertSame(0, DB::table('listing_reviews')->where('listing_id', $listingId)->count());
        $this->assertSame(0, DB::table('audit_logs')->where('entity_id', $listingId)->count());
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function invalidModerationTransitionProvider(): array
    {
        return [
            'approve draft' => ['draft', 'approve', []],
            'approve open' => ['open', 'approve', []],
            'approve sold_out' => ['sold_out', 'approve', []],
            'approve closed' => ['closed', 'approve', []],
            'approve rejected' => ['rejected', 'approve', []],
            'approve hidden' => ['hidden', 'approve', []],
            'reject draft' => ['draft', 'reject', ['reason' => 'Lý do hợp lệ']],
            'reject open' => ['open', 'reject', ['reason' => 'Lý do hợp lệ']],
            'reject closed' => ['closed', 'reject', ['reason' => 'Lý do hợp lệ']],
            'reject hidden' => ['hidden', 'reject', ['reason' => 'Lý do hợp lệ']],
            'hide draft' => ['draft', 'hide', ['reason' => 'Lý do ẩn hợp lệ']],
            'hide pending_review' => ['pending_review', 'hide', ['reason' => 'Lý do ẩn hợp lệ']],
            'hide closed' => ['closed', 'hide', ['reason' => 'Lý do ẩn hợp lệ']],
            'hide rejected' => ['rejected', 'hide', ['reason' => 'Lý do ẩn hợp lệ']],
            'hide hidden' => ['hidden', 'hide', ['reason' => 'Lý do ẩn hợp lệ']],
            'unhide draft' => ['draft', 'unhide', []],
            'unhide pending_review' => ['pending_review', 'unhide', []],
            'unhide open' => ['open', 'unhide', []],
            'unhide sold_out' => ['sold_out', 'unhide', []],
            'unhide closed' => ['closed', 'unhide', []],
            'unhide rejected' => ['rejected', 'unhide', []],
        ];
    }

    public function test_moderation_rolls_back_listing_review_and_audit_when_audit_log_creation_fails(): void
    {
        $catalog = $this->seedCatalog();
        $admin = $this->createUser(RoleCode::Admin, 'admin-rb@example.test');
        $adminToken = $this->issueToken($admin);
        [, $farm] = $this->createFarmerWithFarm('farmer-rb@example.test', $catalog['area1']);

        $pendingId = $this->insertListing($farm->id, $catalog, ['status' => 'pending_review', 'published_at' => null]);
        $openId = $this->insertListing($farm->id, $catalog, ['status' => 'open']);

        Event::listen(
            'eloquent.creating: '.AuditLog::class,
            static function (): void {
                throw new RuntimeException('Simulated audit log write failure');
            }
        );

        $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$pendingId.'/approve')
            ->assertStatus(500);

        $this->assertSame('pending_review', DB::table('supply_listings')->where('id', $pendingId)->value('status'));
        $this->assertNull(DB::table('supply_listings')->where('id', $pendingId)->value('published_at'));
        $this->assertSame(0, DB::table('listing_reviews')->where('listing_id', $pendingId)->count());
        $this->assertSame(0, DB::table('audit_logs')->count());

        $this->withToken($adminToken)
            ->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$openId.'/hide', ['reason' => 'Lý do ẩn kiểm thử rollback'])
            ->assertStatus(500);

        $this->assertSame('open', DB::table('supply_listings')->where('id', $openId)->value('status'));
        $this->assertSame(0, DB::table('listing_reviews')->where('listing_id', $openId)->count());
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_auth_role_and_inactive_admin_guards_protect_all_six_admin_supply_endpoints(): void
    {
        $catalog = $this->seedCatalog();
        [$ownerFarmer, $farm] = $this->createFarmerWithFarm('owner-blocked@example.test', $catalog['area1']);
        $trader = $this->createUser(RoleCode::Trader, 'trader-blocked@example.test');
        $customer = $this->createUser(RoleCode::Customer, 'customer-blocked@example.test');
        $lockedAdmin = $this->createUser(RoleCode::Admin, 'locked-admin@example.test');
        $lockedAdmin->status = UserStatus::Locked;
        $lockedAdmin->save();

        $listingId = $this->insertListing($farm->id, $catalog, ['status' => 'pending_review']);

        // Guest without Accept -> 401 JSON on all 6 endpoints
        $this->get(self::ADMIN_LISTINGS_ENDPOINT)->assertUnauthorized()->assertJsonStructure(['message']);
        $this->get(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId)->assertUnauthorized()->assertJsonStructure(['message']);
        $this->post(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/approve')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->post(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/reject', ['reason' => 'Lý do hợp lệ'])->assertUnauthorized()->assertJsonStructure(['message']);
        $this->post(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/hide', ['reason' => 'Lý do hợp lệ'])->assertUnauthorized()->assertJsonStructure(['message']);
        $this->post(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/unhide')->assertUnauthorized()->assertJsonStructure(['message']);

        // Owner FARMER, TRADER, CUSTOMER, Locked ADMIN -> 403 on all 6 endpoints
        foreach ([$ownerFarmer, $trader, $customer, $lockedAdmin] as $blockedUser) {
            $token = $this->issueToken($blockedUser);

            Auth::forgetGuards();
            $this->withToken($token)->getJson(self::ADMIN_LISTINGS_ENDPOINT)->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($token)->getJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId)->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($token)->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/approve')->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($token)->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/reject', ['reason' => 'Lý do hợp lệ'])->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($token)->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/hide', ['reason' => 'Lý do hợp lệ'])->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($token)->postJson(self::ADMIN_LISTINGS_ENDPOINT.'/'.$listingId.'/unhide')->assertForbidden();
        }

        $this->assertSame('pending_review', DB::table('supply_listings')->where('id', $listingId)->value('status'));
        $this->assertSame(0, DB::table('listing_reviews')->count());
        $this->assertSame(0, DB::table('audit_logs')->count());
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
            'title' => 'Tôm hùm kiểm duyệt Sông Cầu',
            'description' => 'Mô tả nguồn cung kiểm duyệt',
            'reference_price' => '1300000',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
            'expected_harvest_date' => '2026-12-20',
            'status' => 'pending_review',
            'rejected_reason' => null,
            'published_at' => null,
            'closed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ], $overrides));
    }

    private function insertImage(int $listingId, int $sortOrder = 0, bool $isCover = false): int
    {
        $relativePath = 'supply-images/'.$listingId.'/'.uniqid('adm-', true).'.png';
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

    private function insertReview(
        int $listingId,
        int $adminId,
        string $action,
        ?string $reason = null,
        mixed $createdAt = null,
    ): int {
        return (int) DB::table('listing_reviews')->insertGetId([
            'listing_id' => $listingId,
            'admin_id' => $adminId,
            'action' => $action,
            'reason' => $reason,
            'created_at' => $createdAt ?? now(),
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
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->verified_at = now();
        $farm->save();

        return [$farmer, $farm];
    }

    private function createUser(RoleCode $roleCode, string $email): User
    {
        $user = new User([
            'full_name' => 'Admin Mod Test '.$roleCode->value,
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
