<?php

declare(strict_types=1);

namespace Tests\Feature\Verification;

use App\Enums\AuditAction;
use App\Enums\FarmVerificationStatus;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Farm;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AdminVerificationApiTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_VERIFICATION_ENDPOINT = '/api/v1/admin/verification-requests';

    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8b8AAAAASUVORK5CYII=';

    public function test_admin_lists_verification_requests_defaulting_to_pending_ordered_fifo_with_filters_pagination_and_no_n_plus_one(): void
    {
        $admin = $this->createUser(RoleCode::Admin, 'admin-queue@example.test');
        $adminToken = $this->issueToken($admin);

        [, $farm1] = $this->createFarmerWithFarm('queue-1@example.test', FarmVerificationStatus::Pending);
        [, $farm2] = $this->createFarmerWithFarm('queue-2@example.test', FarmVerificationStatus::Pending);
        [, $farm3] = $this->createFarmerWithFarm('queue-3@example.test', FarmVerificationStatus::Verified);
        [, $farm4] = $this->createFarmerWithFarm('queue-4@example.test', FarmVerificationStatus::Rejected);

        $newerPendingId = $this->insertVerificationRequest($farm2->id, 'pending', null, now()->subHour());
        $olderPendingId = $this->insertVerificationRequest($farm1->id, 'pending', null, now()->subHours(5));
        $approvedId = $this->insertVerificationRequest($farm3->id, 'approved', 'Đã xác minh', now()->subHours(10), $admin->id);
        $rejectedId = $this->insertVerificationRequest($farm4->id, 'rejected', 'Ảnh bị mờ', now()->subHours(8), $admin->id);

        foreach ([$newerPendingId, $olderPendingId, $approvedId, $rejectedId] as $reqId) {
            $this->insertVerificationDocument($reqId);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $pendingList = $this->withToken($adminToken)
            ->getJson(self::ADMIN_VERIFICATION_ENDPOINT)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'farm_id',
                        'status',
                        'submitted_at',
                        'reviewed_at',
                        'review_note',
                        'farm' => [
                            'id',
                            'name',
                            'representative_name',
                            'phone',
                            'address',
                            'verification_status',
                            'area' => ['id', 'code', 'name', 'level'],
                        ],
                        'reviewer',
                        'documents' => [
                            '*' => ['id', 'doc_type', 'original_name', 'mime_type', 'size_bytes', 'download_url', 'created_at'],
                        ],
                    ],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonMissingPath('data.0.documents.0.storage_path')
            ->assertJsonMissingPath('data.0.documents.0.storage_disk');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Mặc định chỉ trả pending, xếp FIFO submitted_at ASC, id ASC
        $this->assertSame([$olderPendingId, $newerPendingId], array_column($pendingList->json('data'), 'id'));

        $docQueries = array_filter(
            $queries,
            static fn (array $entry): bool => str_contains(strtolower($entry['query']), 'from `verification_documents`')
        );
        $this->assertCount(1, $docQueries);

        $approvedList = $this->withToken($adminToken)
            ->getJson(self::ADMIN_VERIFICATION_ENDPOINT.'?status=approved')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->assertSame([$approvedId], array_column($approvedList->json('data'), 'id'));

        $rejectedList = $this->withToken($adminToken)
            ->getJson(self::ADMIN_VERIFICATION_ENDPOINT.'?status=rejected')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->assertSame([$rejectedId], array_column($rejectedList->json('data'), 'id'));

        $allPageTwo = $this->withToken($adminToken)
            ->getJson(self::ADMIN_VERIFICATION_ENDPOINT.'?status=all&per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2);
        $this->assertSame([$olderPendingId, $newerPendingId], array_column($allPageTwo->json('data'), 'id'));
    }

    #[DataProvider('invalidAdminListQueryProvider')]
    public function test_admin_list_rejects_invalid_query_parameters_with_422_without_accept_header(
        string $query,
        string $errorField,
    ): void {
        $admin = $this->createUser(RoleCode::Admin, 'admin-bad-query@example.test');
        $adminToken = $this->issueToken($admin);

        $this->withToken($adminToken)
            ->get(self::ADMIN_VERIFICATION_ENDPOINT.'?'.$query)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$errorField]]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidAdminListQueryProvider(): array
    {
        return [
            'invalid status' => ['status=verified', 'status'],
            'per_page below min' => ['per_page=0', 'per_page'],
            'per_page above max' => ['per_page=101', 'per_page'],
            'page below min' => ['page=0', 'page'],
        ];
    }

    public function test_admin_can_view_request_detail_and_missing_request_returns_clean_404(): void
    {
        $admin = $this->createUser(RoleCode::Admin, 'admin-detail@example.test');
        $adminToken = $this->issueToken($admin);

        [, $farm] = $this->createFarmerWithFarm('detail-farm@example.test', FarmVerificationStatus::Pending);
        $reqId = $this->insertVerificationRequest($farm->id, 'pending');
        $docId = $this->insertVerificationDocument($reqId);

        $this->withToken($adminToken)
            ->getJson(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId)
            ->assertOk()
            ->assertJsonPath('data.id', $reqId)
            ->assertJsonPath('data.farm.id', $farm->id)
            ->assertJsonPath('data.farm.area.code', 'PHUONG_XUAN_DAI')
            ->assertJsonPath('data.documents.0.id', $docId)
            ->assertJsonPath('data.documents.0.download_url', '/api/v1/verification-documents/'.$docId.'/download')
            ->assertJsonMissingPath('data.documents.0.storage_path')
            ->assertJsonMissingPath('data.documents.0.storage_disk');

        $notFound = $this->withToken($adminToken)
            ->get(self::ADMIN_VERIFICATION_ENDPOINT.'/999999')
            ->assertNotFound()
            ->assertJsonStructure(['message']);

        $message = (string) $notFound->json('message');
        $this->assertStringNotContainsString('The route', $message);
        $this->assertStringNotContainsString('App\\Models', $message);
    }

    /**
     * US23, FR11, FR48, BR04, AC05: Admin duyệt hồ sơ pending -> approved, đồng bộ farms.verification_status = verified, verified_at != null, pending_farm_id = null và ghi audit_logs.
     */
    public function test_admin_can_approve_pending_request_syncs_farm_and_records_audit_log(): void
    {
        $admin = $this->createUser(RoleCode::Admin, 'admin-approve@example.test');
        $adminToken = $this->issueToken($admin);

        [, $farm] = $this->createFarmerWithFarm('approve-farm@example.test', FarmVerificationStatus::Pending);
        $reqId = $this->insertVerificationRequest($farm->id, 'pending');
        $this->insertVerificationDocument($reqId);

        $response = $this->withToken($adminToken)
            ->postJson(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId.'/approve', [
                'review_note' => '  Hồ sơ hợp lệ, đã đối chiếu giấy tờ  ',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $reqId)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.review_note', 'Hồ sơ hợp lệ, đã đối chiếu giấy tờ')
            ->assertJsonPath('data.reviewer.id', $admin->id)
            ->assertJsonPath('data.farm.verification_status', 'verified')
            ->assertJsonStructure(['data', 'message']);

        $reqRow = DB::table('verification_requests')->where('id', $reqId)->first();
        $farmRow = DB::table('farms')->where('id', $farm->id)->first();

        $this->assertNotNull($reqRow);
        $this->assertSame('approved', $reqRow->status);
        $this->assertSame($admin->id, (int) $reqRow->reviewed_by);
        $this->assertNotNull($reqRow->reviewed_at);
        $this->assertNull($reqRow->pending_farm_id);

        $this->assertNotNull($farmRow);
        $this->assertSame('verified', $farmRow->verification_status);
        $this->assertNotNull($farmRow->verified_at);

        $auditRow = DB::table('audit_logs')
            ->where('action', AuditAction::FarmVerificationApprove->value)
            ->where('entity_id', $reqId)
            ->first();

        $this->assertNotNull($auditRow);
        $this->assertSame($admin->id, (int) $auditRow->actor_user_id);
        $this->assertSame('verification_request', $auditRow->entity_type);
    }

    public function test_admin_can_reject_pending_request_and_farmer_can_resubmit_afterwards(): void
    {
        Storage::fake('private');

        $admin = $this->createUser(RoleCode::Admin, 'admin-reject@example.test');
        $adminToken = $this->issueToken($admin);

        [$farmer, $farm] = $this->createFarmerWithFarm('reject-farm@example.test', FarmVerificationStatus::Pending);
        $reqId = $this->insertVerificationRequest($farm->id, 'pending');
        $this->insertVerificationDocument($reqId);

        $this->withToken($adminToken)
            ->postJson(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId.'/reject', [
                'review_note' => '  Ảnh CCCD bị mờ, vui lòng chụp rõ hơn  ',
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $reqId)
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.review_note', 'Ảnh CCCD bị mờ, vui lòng chụp rõ hơn')
            ->assertJsonPath('data.reviewer.id', $admin->id)
            ->assertJsonPath('data.farm.verification_status', 'rejected')
            ->assertJsonStructure(['data', 'message']);

        $reqRow = DB::table('verification_requests')->where('id', $reqId)->first();
        $farmRow = DB::table('farms')->where('id', $farm->id)->first();

        $this->assertNotNull($reqRow);
        $this->assertSame('rejected', $reqRow->status);
        $this->assertNull($reqRow->pending_farm_id);

        $this->assertNotNull($farmRow);
        $this->assertSame('rejected', $farmRow->verification_status);
        $this->assertNull($farmRow->verified_at);

        $auditRow = DB::table('audit_logs')
            ->where('action', AuditAction::FarmVerificationReject->value)
            ->where('entity_id', $reqId)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame($admin->id, (int) $auditRow->actor_user_id);

        // Sau khi bị từ chối, hộ nuôi gửi lại được hồ sơ mới thành công nhờ pending_farm_id = NULL
        Auth::forgetGuards();
        $farmerToken = $this->issueToken($farmer);
        $this->withToken($farmerToken)
            ->post('/api/v1/farmer/verification-requests', [
                'documents' => [UploadedFile::fake()->createWithContent('cccd_clear.png', (string) base64_decode(self::VALID_PNG_BASE64, true))],
                'doc_types' => ['id_card'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidReviewNoteProvider')]
    public function test_approve_and_reject_validate_review_note_with_422_without_accept_header(
        string $actionSegment,
        array $payload,
    ): void {
        $admin = $this->createUser(RoleCode::Admin, 'admin-bad-note@example.test');
        $adminToken = $this->issueToken($admin);

        [, $farm] = $this->createFarmerWithFarm('bad-note-farm@example.test', FarmVerificationStatus::Pending);
        $reqId = $this->insertVerificationRequest($farm->id, 'pending');

        $this->withToken($adminToken)
            ->post(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId.'/'.$actionSegment, $payload)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['review_note']]);

        $this->assertSame('pending', DB::table('verification_requests')->where('id', $reqId)->value('status'));
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function invalidReviewNoteProvider(): array
    {
        return [
            'reject missing review_note' => ['reject', []],
            'reject whitespace review_note' => ['reject', ['review_note' => '     ']],
            'reject too short review_note' => ['reject', ['review_note' => 'abcd']],
            'reject too long review_note' => ['reject', ['review_note' => str_repeat('a', 501)]],
            'approve too long review_note' => ['approve', ['review_note' => str_repeat('b', 501)]],
        ];
    }

    #[DataProvider('nonPendingTransitionProvider')]
    public function test_approve_and_reject_return_409_for_non_pending_requests(
        string $currentStatus,
        string $actionSegment,
    ): void {
        $admin = $this->createUser(RoleCode::Admin, 'admin-conflict@example.test');
        $adminToken = $this->issueToken($admin);

        $farmStatus = $currentStatus === 'approved'
            ? FarmVerificationStatus::Verified
            : FarmVerificationStatus::Rejected;
        [, $farm] = $this->createFarmerWithFarm('conflict-'.$currentStatus.'-'.$actionSegment.'@example.test', $farmStatus);
        $reqId = $this->insertVerificationRequest($farm->id, $currentStatus, 'Đã xử lý trước đó', now()->subHour(), $admin->id);

        $payload = $actionSegment === 'reject' ? ['review_note' => 'Lý do từ chối hợp lệ'] : [];

        $this->withToken($adminToken)
            ->postJson(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId.'/'.$actionSegment, $payload)
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertSame($currentStatus, DB::table('verification_requests')->where('id', $reqId)->value('status'));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function nonPendingTransitionProvider(): array
    {
        return [
            'approve already approved' => ['approved', 'approve'],
            'reject already approved' => ['approved', 'reject'],
            'approve already rejected' => ['rejected', 'approve'],
            'reject already rejected' => ['rejected', 'reject'],
        ];
    }

    public function test_non_admin_roles_guests_and_inactive_admins_are_blocked_from_admin_verification_endpoints(): void
    {
        [$farmer, $farm] = $this->createFarmerWithFarm('guard-farmer@example.test', FarmVerificationStatus::Pending);
        $reqId = $this->insertVerificationRequest($farm->id, 'pending');

        $trader = $this->createUser(RoleCode::Trader, 'guard-trader@example.test');
        $customer = $this->createUser(RoleCode::Customer, 'guard-customer@example.test');
        $lockedAdmin = $this->createUser(RoleCode::Admin, 'guard-locked-admin@example.test');
        $lockedAdminToken = $this->issueToken($lockedAdmin);
        $lockedAdmin->status = UserStatus::Locked;
        $lockedAdmin->save();

        // Guest without Accept header -> 401 JSON
        $this->get(self::ADMIN_VERIFICATION_ENDPOINT)->assertUnauthorized()->assertJsonStructure(['message']);
        $this->get(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId)->assertUnauthorized()->assertJsonStructure(['message']);
        $this->post(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId.'/approve')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->post(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId.'/reject', ['review_note' => 'Lý do từ chối'])->assertUnauthorized()->assertJsonStructure(['message']);

        foreach ([$farmer, $trader, $customer] as $nonAdmin) {
            $token = $this->issueToken($nonAdmin);
            Auth::forgetGuards();
            $this->withToken($token)->getJson(self::ADMIN_VERIFICATION_ENDPOINT)->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($token)->getJson(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId)->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($token)->postJson(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId.'/approve')->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($token)->postJson(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId.'/reject', ['review_note' => 'Lý do từ chối'])->assertForbidden();
        }

        // Locked admin -> 403
        Auth::forgetGuards();
        $this->withToken($lockedAdminToken)->getJson(self::ADMIN_VERIFICATION_ENDPOINT)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($lockedAdminToken)->postJson(self::ADMIN_VERIFICATION_ENDPOINT.'/'.$reqId.'/approve')->assertForbidden();
    }

    /**
     * ADR-0004 (S2-Q8): Hộ đã verified sửa 4 trường định danh vẫn giữ verified và ghi audit_logs (farm.updated_after_verified);
     * sửa description/phone hoặc hộ chưa verified không ghi action này.
     */
    public function test_verified_farm_identity_updates_keep_verified_and_record_audit_log_only_for_identity_changes(): void
    {
        [$verifiedFarmer, $verifiedFarm] = $this->createFarmerWithFarm(
            'verified-audit@example.test',
            FarmVerificationStatus::Verified
        );
        $originalVerifiedAt = $verifiedFarm->verified_at;
        $newAreaId = (int) Area::query()->where('code', 'PHUONG_SONG_CAU')->value('id');
        $verifiedToken = $this->issueToken($verifiedFarmer);

        // 1. Sửa trường không định danh (description, phone) -> giữ verified, KHÔNG ghi farm.updated_after_verified
        $this->withToken($verifiedToken)
            ->patchJson('/api/v1/farmer/farm', [
                'description' => 'Cập nhật mô tả mới',
                'phone' => '0905999888',
            ])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'verified');

        $this->assertSame(
            0,
            DB::table('audit_logs')
                ->where('action', AuditAction::FarmUpdatedAfterVerified->value)
                ->where('entity_id', $verifiedFarm->id)
                ->count()
        );

        // 2. Sửa các trường định danh (name, representative_name, address, area_id) -> giữ verified + ghi audit_logs
        $this->withToken($verifiedToken)
            ->patchJson('/api/v1/farmer/farm', [
                'name' => 'Hộ nuôi Đã Đổi Tên',
                'representative_name' => 'Trần Văn Mới',
                'address' => 'Khu phố 9, Phường Sông Cầu',
                'area_id' => $newAreaId,
            ])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'verified')
            ->assertJsonPath('data.name', 'Hộ nuôi Đã Đổi Tên');

        $verifiedFarm->refresh();
        $this->assertSame(FarmVerificationStatus::Verified, $verifiedFarm->verification_status);
        $this->assertSame($originalVerifiedAt?->toDateTimeString(), $verifiedFarm->verified_at?->toDateTimeString());

        $auditRow = DB::table('audit_logs')
            ->where('action', AuditAction::FarmUpdatedAfterVerified->value)
            ->where('entity_id', $verifiedFarm->id)
            ->first();

        $this->assertNotNull($auditRow);
        $this->assertSame($verifiedFarmer->id, (int) $auditRow->actor_user_id);
        $this->assertSame('farm', $auditRow->entity_type);

        $oldValues = json_decode((string) $auditRow->old_values, true);
        $newValues = json_decode((string) $auditRow->new_values, true);
        $this->assertSame('Hộ nuôi verified-audit@example.test', $oldValues['name'] ?? null);
        $this->assertSame('Hộ nuôi Đã Đổi Tên', $newValues['name'] ?? null);
        $this->assertSame($newAreaId, $newValues['area_id'] ?? null);

        // 3. Hộ chưa verified sửa name -> KHÔNG ghi farm.updated_after_verified
        [$unverifiedFarmer, $unverifiedFarm] = $this->createFarmerWithFarm(
            'unverified-no-audit@example.test',
            FarmVerificationStatus::Unsubmitted
        );
        Auth::forgetGuards();
        $this->withToken($this->issueToken($unverifiedFarmer))
            ->patchJson('/api/v1/farmer/farm', ['name' => 'Hộ chưa xác minh đổi tên'])
            ->assertOk();

        $this->assertSame(
            0,
            DB::table('audit_logs')
                ->where('action', AuditAction::FarmUpdatedAfterVerified->value)
                ->where('entity_id', $unverifiedFarm->id)
                ->count()
        );
    }

    private function insertVerificationRequest(
        int $farmId,
        string $status,
        ?string $reviewNote = null,
        mixed $submittedAt = null,
        ?int $reviewedBy = null,
    ): int {
        $timestamp = $submittedAt ?? now();

        return (int) DB::table('verification_requests')->insertGetId([
            'farm_id' => $farmId,
            'status' => $status,
            'submitted_at' => $timestamp,
            'reviewed_by' => $reviewedBy,
            'reviewed_at' => $status === 'pending' ? null : $timestamp,
            'review_note' => $reviewNote,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    private function insertVerificationDocument(int $requestId): int
    {
        return (int) DB::table('verification_documents')->insertGetId([
            'request_id' => $requestId,
            'doc_type' => 'id_card',
            'storage_disk' => 'private',
            'storage_path' => sprintf('verification/1/%d/uuid.png', $requestId),
            'original_name' => 'cccd.png',
            'mime_type' => 'image/png',
            'size_bytes' => 128,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array{0: User, 1: Farm}
     */
    private function createFarmerWithFarm(
        string $email,
        FarmVerificationStatus $status = FarmVerificationStatus::Unsubmitted,
    ): array {
        $this->seed(CatalogSeeder::class);
        $areaId = (int) Area::query()->where('code', 'PHUONG_XUAN_DAI')->value('id');

        $farmer = $this->createUser(RoleCode::Farmer, $email);

        $farm = new Farm([
            'name' => 'Hộ nuôi '.$email,
            'representative_name' => 'Nguyễn Văn Đại Diện',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = $status;
        $farm->verified_at = $status === FarmVerificationStatus::Verified ? now()->subDay() : null;
        $farm->save();

        return [$farmer, $farm];
    }

    private function createUser(RoleCode $roleCode, string $email): User
    {
        $user = new User([
            'full_name' => 'Admin Verif Test '.$roleCode->value,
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
