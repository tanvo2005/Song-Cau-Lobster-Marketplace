<?php

declare(strict_types=1);

namespace Tests\Feature\Rfq;

use App\Enums\FarmVerificationStatus;
use App\Enums\QuotationSide;
use App\Enums\QuotationStatus;
use App\Enums\RaftLocationVisibility;
use App\Enums\RaftStatus;
use App\Enums\RfqStatus;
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
use App\Models\TraderProfile;
use App\Models\User;
use App\Support\VndMoney;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AdminRfqApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    public function test_rfqs_table_has_idx_rfq_admin_index(): void
    {
        $indexes = Schema::getIndexes('rfqs');
        $byName = [];
        foreach ($indexes as $index) {
            $byName[$index['name']] = $index['columns'];
        }

        $this->assertArrayHasKey('idx_rfq_admin', $byName);
        $this->assertSame(['status', 'created_at'], $byName['idx_rfq_admin']);
    }

    public function test_auth_role_inactive_guards_and_admin_write_endpoints_remain_403(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261220-ADM001', $ctx['listing1'], $ctx['trader1'], RfqStatus::Quoted);
        $qId = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '25.000');

        $customer = $this->createUser(RoleCode::Customer, 'adm-rfq-cust@example.test');
        $lockedAdmin = $this->createUser(RoleCode::Admin, 'adm-rfq-locked@example.test', UserStatus::Locked);
        $pendingAdmin = $this->createUser(RoleCode::Admin, 'adm-rfq-pending@example.test', UserStatus::Pending);

        // 401 guest không Accept
        $this->get('/api/v1/admin/rfqs')->assertUnauthorized()->assertHeader('Content-Type', 'application/json');
        $this->get("/api/v1/admin/rfqs/{$rfqId}")->assertUnauthorized()->assertHeader('Content-Type', 'application/json');

        // 403 cho TRADER, FARMER, CUSTOMER, locked ADMIN, pending ADMIN
        foreach ([$ctx['trader1'], $ctx['farmer1'], $customer, $lockedAdmin, $pendingAdmin] as $user) {
            Auth::forgetGuards();
            $tok = $this->issueToken($user);
            $this->withToken($tok)->get('/api/v1/admin/rfqs')->assertForbidden()->assertHeader('Content-Type', 'application/json');
            $this->withToken($tok)->get("/api/v1/admin/rfqs/{$rfqId}")->assertForbidden()->assertHeader('Content-Type', 'application/json');
        }

        // Hồi quy bắt buộc (ADR-0006 §19.1): ADMIN gọi mọi endpoint ghi RFQ/Quotation vẫn bị 403
        Auth::forgetGuards();
        $adminTok = $this->issueToken($ctx['admin']);
        $this->withToken($adminTok)->postJson('/api/v1/rfqs', ['listing_id' => $ctx['listing1']->id, 'requested_quantity_kg' => '10.000'])->assertForbidden();
        $this->withToken($adminTok)->postJson("/api/v1/rfqs/{$rfqId}/quotations", ['unit_price' => 1400000, 'quantity_kg' => '10.000'])->assertForbidden();
        $this->withToken($adminTok)->postJson("/api/v1/quotations/{$qId}/counter", ['unit_price' => 1400000, 'quantity_kg' => '10.000'])->assertForbidden();
        $this->withToken($adminTok)->postJson("/api/v1/quotations/{$qId}/reject", ['reason' => 'Admin không được ghi'])->assertForbidden();
        $this->withToken($adminTok)->postJson("/api/v1/quotations/{$qId}/confirm")->assertForbidden();
        $this->withToken($adminTok)->postJson("/api/v1/rfqs/{$rfqId}/reject", ['reason' => 'Admin không được ghi'])->assertForbidden();
        $this->withToken($adminTok)->postJson("/api/v1/rfqs/{$rfqId}/cancel", ['reason' => 'Admin không được ghi'])->assertForbidden();
        $this->withToken($adminTok)->getJson("/api/v1/rfqs/{$rfqId}/contact")->assertForbidden();

        // Không có audit rfq.admin.view nào phát sinh
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'rfq.admin.view')->count());
    }

    public function test_admin_can_list_rfqs_with_filters_sorting_pagination_no_n_plus_one_no_privacy_leak_and_no_audit(): void
    {
        $t0 = Carbon::create(2026, 12, 20, 12, 0, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();

        $rOld = $this->insertRfq('RFQ-20261215-OLD001', $ctx['listing1'], $ctx['trader1'], RfqStatus::Expired, $t0->copy()->subDays(5), $t0->copy()->subDays(4));
        $rMid = $this->insertRfq('RFQ-20261218-MID002', $ctx['listing1'], $ctx['trader1'], RfqStatus::Quoted, $t0->copy()->subDays(2), $t0->copy()->subHours(2));
        $rNew = $this->insertRfq('RFQ-20261220-NEW003', $ctx['listing2'], $ctx['trader2'], RfqStatus::Accepted, $t0->copy()->subHours(3), $t0->copy()->subMinutes(10));
        $this->insertQuotation($rMid, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');

        $adminTok = $this->issueToken($ctx['admin']);

        Model::preventLazyLoading(true);

        // Mặc định sắp xếp updated_at DESC, id DESC; phân trang default 20
        $res = $this->withToken($adminTok)->getJson('/api/v1/admin/rfqs');
        $res->assertOk()
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.id', $rNew)
            ->assertJsonPath('data.1.id', $rMid)
            ->assertJsonPath('data.2.id', $rOld)
            ->assertJsonPath('data.1.seller_farm.name', 'Hộ nuôi Xuân Đài 1')
            ->assertJsonPath('data.1.buyer.display_name', $ctx['trader1']->full_name)
            ->assertJsonPath('data.1.buyer.business_name', 'Vựa hải sản Biển Đông');

        // Không lộ SĐT, email, địa chỉ, tọa độ bè, closed_by/user id nội bộ
        $rawList = (string) $res->getContent();
        $this->assertNoPrivateLeak($rawList, $ctx);
        $this->assertArrayNotHasKey('buyer_id', $res->json('data.0'));
        $this->assertArrayNotHasKey('closed_by', $res->json('data.0'));

        // Lọc theo status đơn & đa
        $this->withToken($adminTok)->getJson('/api/v1/admin/rfqs?status=quoted,accepted')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Tìm theo mã RFQ (partial + escape %)
        $this->withToken($adminTok)->getJson('/api/v1/admin/rfqs?code=MID002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $rMid);

        $this->withToken($adminTok)->getJson('/api/v1/admin/rfqs?code=%25')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        // Lọc theo khoảng ngày created_at
        $this->withToken($adminTok)->getJson('/api/v1/admin/rfqs?date_from=2026-12-18&date_to=2026-12-20')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Phân trang tùy chỉnh
        $this->withToken($adminTok)->getJson('/api/v1/admin/rfqs?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.id', $rMid);

        // Xem danh sách KHÔNG ghi audit_logs
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'rfq.admin.view')->count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidListQueryProvider(): array
    {
        return [
            'invalid status' => ['status=unknown_status'],
            'per_page below min' => ['per_page=0'],
            'per_page above max' => ['per_page=101'],
            'invalid date_from' => ['date_from=20-12-2026'],
            'date_to before date_from' => ['date_from=2026-12-20&date_to=2026-12-18'],
        ];
    }

    #[DataProvider('invalidListQueryProvider')]
    public function test_admin_list_rejects_invalid_query_params_with_422_json_without_accept_header(string $query): void
    {
        $ctx = $this->createMarketplaceFixture();
        $this->withToken($this->issueToken($ctx['admin']))
            ->get('/api/v1/admin/rfqs?'.$query)
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_admin_can_view_rfq_detail_with_all_versions_agreement_timeline_audit_and_no_privacy_leak(): void
    {
        $t0 = Carbon::create(2026, 12, 20, 14, 0, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261220-DTL001', $ctx['listing1'], $ctx['trader1'], RfqStatus::Accepted, $t0->copy()->subHours(5), $t0->copy()->subHour());

        $this->insertQuotation(
            rfqId: $rfqId,
            versionNo: 1,
            proposedBy: $ctx['farmer1']->id,
            side: QuotationSide::Seller,
            unitPrice: 1500000,
            quantityKg: '40.000',
            status: QuotationStatus::Countered,
            deliveryTerms: 'Giao tại cảng Xuân Đài',
            paymentTerms: 'Chuyển khoản khi cân xong',
            deliveryDate: '2026-12-24',
            note: 'Báo giá đầu V1',
        );
        $v2Id = $this->insertQuotation(
            rfqId: $rfqId,
            versionNo: 2,
            proposedBy: $ctx['trader1']->id,
            side: QuotationSide::Buyer,
            unitPrice: 1420000,
            quantityKg: '40.500',
            status: QuotationStatus::Accepted,
            deliveryTerms: 'Giao sáng sớm 5h',
            paymentTerms: 'Tiền mặt sau cân',
            deliveryDate: '2026-12-25',
            note: 'Thương lái đề xuất chốt V2',
            respondedBy: $ctx['farmer1']->id,
            respondedAt: $t0->copy()->subHour(),
        );

        DB::table('audit_logs')->insert([
            'actor_user_id' => $ctx['farmer1']->id,
            'action' => 'quotation.confirm',
            'entity_type' => 'quotation',
            'entity_id' => $v2Id,
            'old_values' => json_encode(['rfq_status' => 'responding']),
            'new_values' => json_encode(['rfq_status' => 'accepted', 'version_no' => 2]),
            'ip_address' => '127.0.0.1',
            'created_at' => $t0->copy()->subHour(),
        ]);

        // Người ngoài cuộc TRADER2 vẫn bị 404 trên API thường (/api/v1/rfqs/{id})
        $this->withToken($this->issueToken($ctx['trader2']))
            ->getJson("/api/v1/rfqs/{$rfqId}")
            ->assertNotFound();

        Auth::forgetGuards();
        $adminTok = $this->issueToken($ctx['admin']);
        Model::preventLazyLoading(true);

        $res = $this->withToken($adminTok)->getJson("/api/v1/admin/rfqs/{$rfqId}");
        $res->assertOk()
            ->assertJsonPath('data.id', $rfqId)
            ->assertJsonPath('data.code', 'RFQ-20261220-DTL001')
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.display_status', 'accepted')
            ->assertJsonPath('data.is_expired', false)
            ->assertJsonPath('data.seller_farm.name', 'Hộ nuôi Xuân Đài 1')
            ->assertJsonPath('data.buyer.display_name', $ctx['trader1']->full_name)
            ->assertJsonPath('data.buyer.business_name', 'Vựa hải sản Biển Đông')
            ->assertJsonCount(2, 'data.quotations')
            ->assertJsonPath('data.quotations.0.version_no', 1)
            ->assertJsonPath('data.quotations.0.delivery_terms', 'Giao tại cảng Xuân Đài')
            ->assertJsonPath('data.quotations.1.version_no', 2)
            ->assertJsonPath('data.quotations.1.status', 'accepted')
            ->assertJsonPath('data.agreement.quotation_id', $v2Id)
            ->assertJsonPath('data.agreement.estimated_total_vnd', VndMoney::calculateRoundedTotal('40.500', 1420000));

        $timeline = $res->json('data.timeline');
        $this->assertIsArray($timeline);
        $this->assertGreaterThanOrEqual(3, count($timeline));

        // Không lộ SĐT, email, địa chỉ, tọa độ bè, user id nội bộ
        $rawDetail = (string) $res->getContent();
        $this->assertNoPrivateLeak($rawDetail, $ctx);
        $this->assertArrayNotHasKey('closed_by', $res->json('data'));
        $this->assertArrayNotHasKey('buyer_id', $res->json('data'));
        $this->assertArrayNotHasKey('proposed_by', $res->json('data.quotations.0'));
        $this->assertArrayNotHasKey('responded_by', $res->json('data.quotations.1'));

        // Audit rfq.admin.view chỉ lưu rfq_id và admin_id, KHÔNG lưu nội dung trao đổi
        $audit = DB::table('audit_logs')
            ->where('action', 'rfq.admin.view')
            ->where('entity_type', 'rfq')
            ->where('entity_id', $rfqId)
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($ctx['admin']->id, (int) $audit->actor_user_id);
        $newVals = json_decode((string) $audit->new_values, true);
        $this->assertSame(['rfq_id' => $rfqId, 'admin_id' => $ctx['admin']->id], $newVals);
        $this->assertNull($audit->old_values);

        // Kiểm tra thêm: xem được cả RFQ expired/cancelled & ID sai trả 404
        $rCancelled = $this->insertRfq('RFQ-20261220-CAN001', $ctx['listing2'], $ctx['trader2'], RfqStatus::Cancelled);
        DB::table('rfqs')->where('id', $rCancelled)->update(['close_reason' => 'Đổi kế hoạch', 'closed_at' => $t0, 'closed_by' => $ctx['trader2']->id]);
        $this->withToken($adminTok)->getJson("/api/v1/admin/rfqs/{$rCancelled}")
            ->assertOk()
            ->assertJsonPath('data.close_reason', 'Đổi kế hoạch')
            ->assertJsonPath('data.closed_by_side', 'buyer')
            ->assertJsonPath('data.agreement', null);

        foreach (['abc', '0', '-1', '999999'] as $bad) {
            $this->withToken($adminTok)->get("/api/v1/admin/rfqs/{$bad}")
                ->assertNotFound()
                ->assertHeader('Content-Type', 'application/json');
        }
    }

    public function test_admin_rfq_endpoints_enforce_read_rate_limit_returning_429_json(): void
    {
        config(['rfq.read_rate_limit_max_attempts' => 2]);
        $ctx = $this->createMarketplaceFixture();
        $adminTok = $this->issueToken($ctx['admin']);

        $this->withToken($adminTok)->getJson('/api/v1/admin/rfqs')->assertOk();
        $this->withToken($adminTok)->getJson('/api/v1/admin/rfqs')->assertOk();
        $this->withToken($adminTok)->get('/api/v1/admin/rfqs')
            ->assertTooManyRequests()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    /**
     * @param  array{farmer1: User, farmer2: User, trader1: User, trader2: User, farm1: Farm, farm2: Farm}  $ctx
     */
    private function assertNoPrivateLeak(string $rawPayload, array $ctx): void
    {
        foreach ([$ctx['farmer1']->phone, $ctx['farmer2']->phone, $ctx['trader1']->phone, $ctx['trader2']->phone, $ctx['farm1']->phone, $ctx['farm2']->phone] as $phone) {
            $this->assertStringNotContainsString($phone, $rawPayload);
        }
        foreach ([$ctx['farmer1']->email, $ctx['trader1']->email, $ctx['trader2']->email] as $email) {
            $this->assertStringNotContainsString($email, $rawPayload);
        }
        $this->assertStringNotContainsString('Số 10 Xuân Đài, Sông Cầu', $rawPayload);
        $this->assertStringNotContainsString('Quy Nhơn, Bình Định', $rawPayload);
        $this->assertStringNotContainsString('13.4512345', $rawPayload);
        $this->assertStringNotContainsString('109.2234567', $rawPayload);
        $this->assertStringNotContainsString('active_buyer_listing_key', $rawPayload);
        $this->assertStringNotContainsString('accepted_rfq_id', $rawPayload);
    }

    private function insertRfq(
        string $code,
        SupplyListing $listing,
        User $buyer,
        RfqStatus $status,
        ?Carbon $createdAt = null,
        ?Carbon $updatedAt = null,
    ): int {
        $created = $createdAt ?? now();
        $updated = $updatedAt ?? $created;

        return DB::table('rfqs')->insertGetId([
            'code' => $code,
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_farm_id' => $listing->farm_id,
            'species_id' => $listing->species_id,
            'size_grade_id' => $listing->size_grade_id,
            'requested_quantity_kg' => '35.000',
            'target_unit_price' => 1400000,
            'note' => 'Ghi chú RFQ '.$code,
            'status' => $status->value,
            'sent_at' => $created,
            'expires_at' => $created->copy()->addDays(7),
            'created_at' => $created,
            'updated_at' => $updated,
        ]);
    }

    private function insertQuotation(
        int $rfqId,
        int $versionNo,
        int $proposedBy,
        QuotationSide $side,
        int $unitPrice,
        string $quantityKg,
        QuotationStatus $status = QuotationStatus::Sent,
        ?string $deliveryTerms = null,
        ?string $paymentTerms = null,
        ?string $deliveryDate = null,
        ?string $note = null,
        ?int $respondedBy = null,
        ?Carbon $respondedAt = null,
    ): int {
        $now = now();

        return DB::table('quotations')->insertGetId([
            'rfq_id' => $rfqId,
            'version_no' => $versionNo,
            'proposed_by' => $proposedBy,
            'proposer_side' => $side->value,
            'unit_price' => $unitPrice,
            'quantity_kg' => $quantityKg,
            'delivery_terms' => $deliveryTerms,
            'payment_terms' => $paymentTerms,
            'delivery_date' => $deliveryDate,
            'note' => $note,
            'valid_until' => $now->copy()->addDays(3),
            'status' => $status->value,
            'responded_by' => $respondedBy,
            'responded_at' => $respondedAt,
            'created_at' => $now->copy()->subHours(2),
        ]);
    }

    /**
     * @return array{area: Area, species: LobsterSpecies, sizeGrade: SizeGrade, admin: User, farmer1: User, farmer2: User, trader1: User, trader2: User, farm1: Farm, farm2: Farm, listing1: SupplyListing, listing2: SupplyListing}
     */
    private function createMarketplaceFixture(): array
    {
        $this->seed(CatalogSeeder::class);

        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $sizeGrade = SizeGrade::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $admin = $this->createUser(RoleCode::Admin, 'adm-rfq-admin@example.test');
        $farmer1 = $this->createUser(RoleCode::Farmer, 'adm-rfq-farmer1@example.test');
        $farmer2 = $this->createUser(RoleCode::Farmer, 'adm-rfq-farmer2@example.test');
        $trader1 = $this->createUser(RoleCode::Trader, 'adm-rfq-trader1@example.test');
        $trader2 = $this->createUser(RoleCode::Trader, 'adm-rfq-trader2@example.test');

        TraderProfile::query()->create([
            'user_id' => $trader1->id,
            'business_name' => 'Vựa hải sản Biển Đông',
            'address' => 'Quy Nhơn, Bình Định',
        ]);

        $farm1 = new Farm([
            'name' => 'Hộ nuôi Xuân Đài 1',
            'representative_name' => 'Nguyễn Văn Một',
            'phone' => '0905711111',
            'address' => 'Số 10 Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm1->owner_user_id = $farmer1->id;
        $farm1->verification_status = FarmVerificationStatus::Verified;
        $farm1->save();

        $farm2 = new Farm([
            'name' => 'Hộ nuôi Xuân Đài 2',
            'representative_name' => 'Nguyễn Văn Hai',
            'phone' => '0905722222',
            'address' => 'Số 20 Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm2->owner_user_id = $farmer2->id;
        $farm2->verification_status = FarmVerificationStatus::Verified;
        $farm2->save();

        $raft = new Raft([
            'code' => 'BE-ADM-01',
            'name' => 'Bè bí mật',
            'area_id' => $area->id,
            'latitude' => 13.4512345,
            'longitude' => 109.2234567,
        ]);
        $raft->farm_id = $farm1->id;
        $raft->status = RaftStatus::Active;
        $raft->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft->save();

        $listing1 = new SupplyListing([
            'raft_id' => $raft->id,
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm bông 1',
            'reference_price' => 1420000,
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing1->farm_id = $farm1->id;
        $listing1->area_id = $area->id;
        $listing1->status = SupplyListingStatus::Open;
        $listing1->save();

        $listing2 = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm xanh 2',
            'reference_price' => 1320000,
            'expected_quantity_kg' => '80.000',
            'available_quantity_kg' => '60.000',
        ]);
        $listing2->farm_id = $farm2->id;
        $listing2->area_id = $area->id;
        $listing2->status = SupplyListingStatus::Open;
        $listing2->save();

        return compact('area', 'species', 'sizeGrade', 'admin', 'farmer1', 'farmer2', 'trader1', 'trader2', 'farm1', 'farm2', 'listing1', 'listing2');
    }

    private function createUser(RoleCode $roleCode, string $email, UserStatus $status = UserStatus::Active): User
    {
        $role = Role::query()->where('code', $roleCode->value)->firstOrFail();
        $user = new User([
            'full_name' => 'Người dùng '.$roleCode->value,
            'email' => $email,
            'phone' => '0905'.(string) random_int(100000, 999999),
            'password' => 'Password123!',
        ]);
        $user->role_id = $role->id;
        $user->status = $status;
        $user->save();

        return $user;
    }

    private function issueToken(User $user): string
    {
        return $user->createToken('test-adm-rfq-token')->plainTextToken;
    }
}
