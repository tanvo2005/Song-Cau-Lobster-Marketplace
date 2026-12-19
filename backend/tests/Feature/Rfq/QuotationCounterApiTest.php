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
use App\Models\AuditLog;
use App\Models\Farm;
use App\Models\LobsterSpecies;
use App\Models\Quotation;
use App\Models\Raft;
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\TraderProfile;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class QuotationCounterApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Model::preventLazyLoading(false);
        AuditLog::flushEventListeners();
        Quotation::flushEventListeners();

        parent::tearDown();
    }

    public function test_multi_round_counter_negotiation_updates_previous_version_rfq_turn_deadline_at_and_writes_sanitized_audit(): void
    {
        $t0 = Carbon::create(2026, 12, 19, 10, 0, 0, (string) config('app.timezone'));
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        // Cố tình đặt rfqs.expires_at ĐÃ QUÁ HẠN trong quá khứ để xác nhận Q-S4-11:
        // khi RFQ đã có báo giá (quoted/responding), counter CHỈ kiểm quotation.valid_until, KHÔNG kiểm rfqs.expires_at.
        $rfqId = $this->insertRfq(
            code: 'RFQ-20261219-CNT001',
            listing: $ctx['listing'],
            buyer: $ctx['trader1'],
            status: RfqStatus::Quoted,
            expiresAt: $t0->copy()->subDay(),
        );
        $v1Id = $this->insertQuotation(
            rfqId: $rfqId,
            versionNo: 1,
            proposedBy: $ctx['farmer1']->id,
            side: QuotationSide::Seller,
            unitPrice: 1450000,
            quantityKg: '40.000',
            validUntil: $t0->copy()->addDays(2),
            status: QuotationStatus::Sent,
            deliveryTerms: 'Giao tại bến Xuân Đài',
            paymentTerms: 'Chuyển khoản khi nhận hàng',
            deliveryDate: '2026-12-23',
        );

        $traderToken = $this->issueToken($ctx['trader1']);
        $farmerToken = $this->issueToken($ctx['farmer1']);

        // Vòng 2: Thương lái counter V1 -> V2 (RFQ: quoted -> responding)
        $t1 = $t0->copy()->addHours(2);
        Carbon::setTestNow($t1);
        Model::preventLazyLoading(true);

        $v2Res = $this->withToken($traderToken)->postJson("/api/v1/quotations/{$v1Id}/counter", [
            'unit_price' => 1380000,
            'quantity_kg' => '45.500',
            'delivery_terms' => '  Giao tại bến Xuân Đài lúc 5h sáng  ',
            'payment_terms' => '  Chuyển khoản ngoại tuyến sau cân thực tế  ',
            'delivery_date' => '2026-12-24',
            'note' => '  Đề xuất giá tốt hơn cho đơn lớn  ',
            // Các trường nội bộ phải bị bỏ qua
            'rfq_id' => 999999,
            'version_no' => 99,
            'proposed_by' => $ctx['farmer1']->id,
            'proposer_side' => 'seller',
            'status' => 'accepted',
            'valid_until' => '2030-01-01T00:00:00Z',
        ]);

        $v2Res->assertCreated()
            ->assertJsonPath('data.rfq_id', $rfqId)
            ->assertJsonPath('data.version_no', 2)
            ->assertJsonPath('data.proposer_side', 'buyer')
            ->assertJsonPath('data.unit_price', 1380000)
            ->assertJsonPath('data.quantity_kg', '45.500')
            ->assertJsonPath('data.delivery_terms', 'Giao tại bến Xuân Đài lúc 5h sáng')
            ->assertJsonPath('data.payment_terms', 'Chuyển khoản ngoại tuyến sau cân thực tế')
            ->assertJsonPath('data.delivery_date', '2026-12-24')
            ->assertJsonPath('data.note', 'Đề xuất giá tốt hơn cho đơn lớn')
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.proposed_by.id', $ctx['trader1']->id);

        $v2Id = (int) $v2Res->json('data.id');
        $v2ValidUntil = Carbon::parse((string) $v2Res->json('data.valid_until'));
        $this->assertTrue($v2ValidUntil->equalTo($t1->copy()->addDays(3)));

        // Phiên bản V1 chuyển sang countered, nội dung thương mại bất biến giữ nguyên
        $v1Row = DB::table('quotations')->where('id', $v1Id)->first();
        $this->assertNotNull($v1Row);
        $this->assertSame('countered', $v1Row->status);
        $this->assertSame($ctx['trader1']->id, (int) $v1Row->responded_by);
        $this->assertNotNull($v1Row->responded_at);
        $this->assertSame(1450000, (int) $v1Row->unit_price);
        $this->assertSame('40.000', $v1Row->quantity_kg);

        // RFQ chuyển sang responding
        $this->assertSame('responding', DB::table('rfqs')->where('id', $rfqId)->value('status'));

        // Audit quotation.counter không chứa văn bản tự do
        $auditV2 = DB::table('audit_logs')
            ->where('action', 'quotation.counter')
            ->where('entity_type', 'quotation')
            ->where('entity_id', $v2Id)
            ->first();
        $this->assertNotNull($auditV2);
        $this->assertSame($ctx['trader1']->id, (int) $auditV2->actor_user_id);
        $oldVals = json_decode((string) $auditV2->old_values, true);
        $newVals = json_decode((string) $auditV2->new_values, true);
        $this->assertSame($v1Id, $oldVals['previous_quotation_id'] ?? null);
        $this->assertSame(1, $oldVals['previous_version_no'] ?? null);
        $this->assertSame(1450000, $oldVals['unit_price'] ?? null);
        $this->assertSame(2, $newVals['version_no'] ?? null);
        $this->assertSame(1380000, $newVals['unit_price'] ?? null);
        $this->assertArrayNotHasKey('note', $newVals);
        $this->assertArrayNotHasKey('delivery_terms', $newVals);
        $this->assertArrayNotHasKey('payment_terms', $newVals);

        // Không lộ thông tin liên hệ hay tọa độ bè
        $rawV2 = (string) $v2Res->getContent();
        $this->assertStringNotContainsString($ctx['trader1']->phone, $rawV2);
        $this->assertStringNotContainsString($ctx['farmer1']->phone, $rawV2);
        $this->assertStringNotContainsString('13.4512345', $rawV2);
        $this->assertStringNotContainsString('accepted_rfq_id', $rawV2);

        // Vòng 3: Hộ nuôi counter V2 -> V3 (RFQ: responding -> quoted)
        Auth::forgetGuards();
        $t2 = $t1->copy()->addHours(3);
        Carbon::setTestNow($t2);

        $v3Res = $this->withToken($farmerToken)->postJson("/api/v1/quotations/{$v2Id}/counter", [
            'unit_price' => 1410000,
            'quantity_kg' => '45.500',
            'delivery_terms' => 'Giao tại bến Xuân Đài lúc 5h sáng',
            'payment_terms' => 'Chuyển khoản ngoại tuyến sau cân thực tế',
            'delivery_date' => '2026-12-24',
        ]);

        $v3Res->assertCreated()
            ->assertJsonPath('data.version_no', 3)
            ->assertJsonPath('data.proposer_side', 'seller')
            ->assertJsonPath('data.unit_price', 1410000);

        $v3ValidUntil = Carbon::parse((string) $v3Res->json('data.valid_until'));
        $this->assertTrue($v3ValidUntil->equalTo($t2->copy()->addDays(3)));
        $this->assertSame('quoted', DB::table('rfqs')->where('id', $rfqId)->value('status'));
        $this->assertSame('countered', DB::table('quotations')->where('id', $v2Id)->value('status'));

        // Kiểm tra chi tiết RFQ phản ánh đúng 3 phiên bản, turn = buyer và deadline_at = V3.valid_until
        $this->withToken($farmerToken)->getJson("/api/v1/rfqs/{$rfqId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'quoted')
            ->assertJsonPath('data.turn', 'buyer')
            ->assertJsonPath('data.deadline_at', $v3ValidUntil->toISOString())
            ->assertJsonCount(3, 'data.quotations');
    }

    public function test_unauthenticated_guest_receives_401_json_without_accept_header(): void
    {
        $this->post('/api/v1/quotations/1/counter', [
            'unit_price' => 1350000,
            'quantity_kg' => '10.000',
        ])
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    /**
     * @return array<string, array{0: RoleCode}>
     */
    public static function forbiddenRolesProvider(): array
    {
        return [
            'customer' => [RoleCode::Customer],
            'admin' => [RoleCode::Admin],
        ];
    }

    #[DataProvider('forbiddenRolesProvider')]
    public function test_customer_and_admin_receive_403_json_without_accept_header(RoleCode $roleCode): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-CF403', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $v1Id = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller);

        $user = $this->createUser($roleCode, 'counter-forb-'.$roleCode->value.'@example.test');
        $this->withToken($this->issueToken($user))->post("/api/v1/quotations/{$v1Id}/counter", [
            'unit_price' => 1350000,
            'quantity_kg' => '20.000',
        ])
            ->assertForbidden()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    /**
     * @return array<string, array{0: RoleCode, 1: UserStatus}>
     */
    public static function inactiveUsersProvider(): array
    {
        return [
            'locked trader' => [RoleCode::Trader, UserStatus::Locked],
            'pending trader' => [RoleCode::Trader, UserStatus::Pending],
            'locked farmer' => [RoleCode::Farmer, UserStatus::Locked],
            'pending farmer' => [RoleCode::Farmer, UserStatus::Pending],
        ];
    }

    #[DataProvider('inactiveUsersProvider')]
    public function test_inactive_trader_or_farmer_receives_403_json(RoleCode $roleCode, UserStatus $status): void
    {
        $this->seed(CatalogSeeder::class);
        $user = $this->createUser($roleCode, 'counter-inact-'.$roleCode->value.'-'.$status->value.'@example.test', $status);

        $this->withToken($this->issueToken($user))->postJson('/api/v1/quotations/1/counter', [
            'unit_price' => 1350000,
            'quantity_kg' => '20.000',
        ])
            ->assertForbidden()
            ->assertJsonStructure(['message']);
    }

    public function test_outsiders_farmer_without_farm_and_invalid_ids_receive_uniform_404_json_without_accept_header(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-CIDOR', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $v1Id = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller);

        $payload = ['unit_price' => 1350000, 'quantity_kg' => '20.000'];

        // Thương lái khác -> 404
        $this->withToken($this->issueToken($ctx['trader2']))->post("/api/v1/quotations/{$v1Id}/counter", $payload)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);

        // Hộ nuôi khác -> 404
        Auth::forgetGuards();
        $this->withToken($this->issueToken($ctx['farmer2']))->post("/api/v1/quotations/{$v1Id}/counter", $payload)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);

        // Hộ nuôi chưa tạo hồ sơ hộ -> 404
        Auth::forgetGuards();
        $noFarmFarmer = $this->createUser(RoleCode::Farmer, 'counter-nofarm@example.test');
        $this->withToken($this->issueToken($noFarmFarmer))->post("/api/v1/quotations/{$v1Id}/counter", $payload)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);

        // ID không tồn tại hoặc sai định dạng -> 404
        Auth::forgetGuards();
        $traderToken = $this->issueToken($ctx['trader1']);
        foreach (['9999999', 'abc', '0', '-1', '1.5'] as $badId) {
            $this->withToken($traderToken)->post("/api/v1/quotations/{$badId}/counter", $payload)
                ->assertNotFound()
                ->assertHeader('Content-Type', 'application/json')
                ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);
        }
    }

    public function test_error_priority_order_matches_spec_step_by_step(): void
    {
        $now = Carbon::create(2026, 12, 19, 15, 0, 0, (string) config('app.timezone'));
        Carbon::setTestNow($now);
        config(['rfq.max_quotation_versions' => 2]);

        $ctx = $this->createMarketplaceFixture();
        $traderToken = $this->issueToken($ctx['trader1']);
        $farmerToken = $this->issueToken($ctx['farmer1']);

        // (i) RFQ không còn thương lượng (accepted) thắng (ii) bản cũ, (iii) sai lượt, (iv) hết hạn, (v) đạt tối đa, (vi) tin ẩn, (vii) vượt tồn, (viii) giống hệt
        $ctx['listing']->status = SupplyListingStatus::Hidden;
        $ctx['listing']->save();

        $rfqEnded = $this->insertRfq('RFQ-20261219-PRI001', $ctx['listing'], $ctx['trader1'], RfqStatus::Accepted);
        $oldV1 = $this->insertQuotation($rfqEnded, 1, $ctx['trader1']->id, QuotationSide::Buyer, 1400000, '20.000', $now->copy()->subHour(), QuotationStatus::Countered);
        $this->insertQuotation($rfqEnded, 2, $ctx['farmer1']->id, QuotationSide::Seller, 1400000, '20.000', $now->copy()->subMinute(), QuotationStatus::Accepted);

        $this->withToken($traderToken)->postJson("/api/v1/quotations/{$oldV1}/counter", [
            'unit_price' => 1400000,
            'quantity_kg' => '99.000',
        ])
            ->assertConflict()
            ->assertExactJson(['message' => 'Yêu cầu báo giá không còn trong trạng thái thương lượng.']);

        // (ii) Không còn là phiên bản mới nhất thắng (iii) sai lượt, (iv) hết hạn, (v) đạt tối đa, (vi) tin ẩn, (vii) vượt tồn
        $listing2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin Pri 2');
        $listing2->status = SupplyListingStatus::Hidden;
        $listing2->save();

        $rfqOutdated = $this->insertRfq('RFQ-20261219-PRI002', $listing2, $ctx['trader1'], RfqStatus::Quoted);
        $v1Outdated = $this->insertQuotation($rfqOutdated, 1, $ctx['trader1']->id, QuotationSide::Buyer, 1400000, '20.000', $now->copy()->subHour(), QuotationStatus::Countered);
        $this->insertQuotation($rfqOutdated, 2, $ctx['farmer1']->id, QuotationSide::Seller, 1400000, '20.000', $now->copy()->subMinute(), QuotationStatus::Sent);

        $this->withToken($traderToken)->postJson("/api/v1/quotations/{$v1Outdated}/counter", [
            'unit_price' => 1400000,
            'quantity_kg' => '99.000',
        ])
            ->assertConflict()
            ->assertExactJson(['message' => 'Đề xuất đã được cập nhật hoặc không còn là phiên bản mới nhất.']);

        // (iii) Sai lượt (bên gửi tự counter bản của mình) thắng (iv) hết hạn, (v) đạt tối đa, (vi) tin ẩn, (vii) vượt tồn
        Auth::forgetGuards();
        $v2Latest = (int) DB::table('quotations')->where('rfq_id', $rfqOutdated)->where('version_no', 2)->value('id');
        $this->withToken($farmerToken)->postJson("/api/v1/quotations/{$v2Latest}/counter", [
            'unit_price' => 1400000,
            'quantity_kg' => '99.000',
        ])
            ->assertConflict()
            ->assertExactJson(['message' => 'Chưa đến lượt bạn phản hồi đề xuất này.']);

        // (iv) Hết hạn đúng biên (valid_until === now) thắng (v) đạt tối đa, (vi) tin ẩn, (vii) vượt tồn
        Auth::forgetGuards();
        DB::table('quotations')->where('id', $v2Latest)->update(['valid_until' => $now]);
        $this->withToken($traderToken)->postJson("/api/v1/quotations/{$v2Latest}/counter", [
            'unit_price' => 1400000,
            'quantity_kg' => '99.000',
        ])
            ->assertConflict()
            ->assertExactJson(['message' => 'Đề xuất báo giá đã hết hạn, không thể đề xuất lại.']);

        // (v) Đạt số vòng tối đa (version_no = 2 >= max 2) thắng (vi) tin ẩn, (vii) vượt tồn
        DB::table('quotations')->where('id', $v2Latest)->update(['valid_until' => $now->copy()->addDays(2)]);
        $this->withToken($traderToken)->postJson("/api/v1/quotations/{$v2Latest}/counter", [
            'unit_price' => 1400000,
            'quantity_kg' => '99.000',
        ])
            ->assertConflict()
            ->assertExactJson(['message' => 'Yêu cầu báo giá đã đạt giới hạn tối đa 2 phiên bản thương lượng. Bạn chỉ có thể chấp nhận hoặc từ chối đề xuất hiện tại.']);

        // (vi) Tin đăng bị ẩn (Q-S4-5(b)) thắng (vii) vượt tồn và (viii) giống hệt
        config(['rfq.max_quotation_versions' => 10]);
        $this->withToken($traderToken)->postJson("/api/v1/quotations/{$v2Latest}/counter", [
            'unit_price' => 1400000,
            'quantity_kg' => '99.000',
        ])
            ->assertConflict()
            ->assertExactJson(['message' => 'Nguồn cung đã bị ẩn, đóng hoặc không còn tồn tại, không thể tiếp tục đề xuất lại.']);

        // (vii) Vượt tồn kho (422 errors.quantity_kg) thắng (viii) đề xuất giống hệt (422 errors.proposal)
        $listing2->status = SupplyListingStatus::Open;
        $listing2->available_quantity_kg = '15.000';
        $listing2->save();
        $this->withToken($traderToken)->postJson("/api/v1/quotations/{$v2Latest}/counter", [
            'unit_price' => 1400000,
            'quantity_kg' => '20.000', // giống hệt V2 nhưng đang vượt tồn 15.000
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity_kg']);

        // (viii) Đề xuất giống hệt phiên bản hiện tại (422 errors.proposal, dù đổi note)
        $listing2->available_quantity_kg = '80.000';
        $listing2->save();
        $resIdentical = $this->withToken($traderToken)->postJson("/api/v1/quotations/{$v2Latest}/counter", [
            'unit_price' => 1400000,
            'quantity_kg' => '20.000',
            'note' => 'Chỉ đổi ghi chú nhưng không đổi 5 trường thương mại',
        ]);
        $resIdentical->assertUnprocessable()
            ->assertJsonValidationErrors(['proposal']);
        $this->assertStringContainsString('Chấp nhận', (string) ($resIdentical->json('errors.proposal.0') ?? ''));
    }

    public function test_lowering_max_quotation_versions_below_existing_count_blocks_counter_with_409_and_preserves_existing_data(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-LOWMAX', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);

        $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000', now()->addDays(2), QuotationStatus::Countered);
        $this->insertQuotation($rfqId, 2, $ctx['trader1']->id, QuotationSide::Buyer, 1380000, '30.000', now()->addDays(2), QuotationStatus::Countered);
        $v3Id = $this->insertQuotation($rfqId, 3, $ctx['farmer1']->id, QuotationSide::Seller, 1410000, '30.000', now()->addDays(2), QuotationStatus::Sent);

        // Giảm cấu hình max_quotation_versions xuống 2 (thấp hơn 3 phiên bản đã tồn tại)
        config(['rfq.max_quotation_versions' => 2]);

        $this->withToken($this->issueToken($ctx['trader1']))->postJson("/api/v1/quotations/{$v3Id}/counter", [
            'unit_price' => 1395000,
            'quantity_kg' => '30.000',
        ])->assertConflict();

        // Dữ liệu 3 phiên bản cũ và trạng thái RFQ tuyệt đối không bị thay đổi
        $this->assertSame(3, DB::table('quotations')->where('rfq_id', $rfqId)->count());
        $this->assertSame('sent', DB::table('quotations')->where('id', $v3Id)->value('status'));
        $this->assertSame('quoted', DB::table('rfqs')->where('id', $rfqId)->value('status'));
    }

    /**
     * @return array<string, array{0: SupplyListingStatus, 1: bool}>
     */
    public static function listingStatusQ5bProvider(): array
    {
        return [
            'open allowed' => [SupplyListingStatus::Open, true],
            'pending_review allowed' => [SupplyListingStatus::PendingReview, true],
            'sold_out allowed' => [SupplyListingStatus::SoldOut, true],
            'rejected allowed' => [SupplyListingStatus::Rejected, true],
            'hidden blocked 409' => [SupplyListingStatus::Hidden, false],
            'closed blocked 409' => [SupplyListingStatus::Closed, false],
        ];
    }

    #[DataProvider('listingStatusQ5bProvider')]
    public function test_q_s4_5b_listing_status_rules_during_counter(SupplyListingStatus $listingStatus, bool $shouldAllow): void
    {
        $ctx = $this->createMarketplaceFixture();
        $ctx['listing']->status = $listingStatus;
        $ctx['listing']->save();

        $rfqId = $this->insertRfq('RFQ-20261219-Q5B001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $v1Id = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');

        $response = $this->withToken($this->issueToken($ctx['trader1']))->postJson("/api/v1/quotations/{$v1Id}/counter", [
            'unit_price' => 1390000,
            'quantity_kg' => '30.000',
        ]);

        if ($shouldAllow) {
            $response->assertCreated()->assertJsonPath('data.version_no', 2);
        } else {
            $response->assertConflict()->assertJsonStructure(['message']);
        }
    }

    public function test_q_s4_5b_blocks_counter_with_409_when_listing_or_farm_is_soft_deleted(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-Q5BDEL', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $v1Id = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');
        $token = $this->issueToken($ctx['trader1']);

        $ctx['listing']->delete();
        $this->withToken($token)->postJson("/api/v1/quotations/{$v1Id}/counter", [
            'unit_price' => 1390000,
            'quantity_kg' => '30.000',
        ])->assertConflict();

        $ctx['listing']->restore();
        $ctx['farm1']->delete();
        $this->withToken($token)->postJson("/api/v1/quotations/{$v1Id}/counter", [
            'unit_price' => 1390000,
            'quantity_kg' => '30.000',
        ])->assertConflict();
    }

    public function test_q_s4_12_identical_comparison_normalizes_whitespace_empty_strings_and_decimals_and_allows_single_commercial_change(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 19, 10, 0, 0, (string) config('app.timezone')));

        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-Q12001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $v1Id = $this->insertQuotation(
            rfqId: $rfqId,
            versionNo: 1,
            proposedBy: $ctx['farmer1']->id,
            side: QuotationSide::Seller,
            unitPrice: 1450000,
            quantityKg: '30.500',
            validUntil: now()->addDays(2),
            status: QuotationStatus::Sent,
            deliveryTerms: 'Giao tại bến Xuân Đài',
            paymentTerms: null,
            deliveryDate: '2026-12-23',
        );

        $token = $this->issueToken($ctx['trader1']);

        // Giống hệt sau trim, "30.5" === "30.500", "" === null, chỉ khác note -> 422
        $this->withToken($token)->post("/api/v1/quotations/{$v1Id}/counter", [
            'unit_price' => 1450000,
            'quantity_kg' => '30.5',
            'delivery_terms' => '   Giao tại bến Xuân Đài   ',
            'payment_terms' => '   ',
            'delivery_date' => '2026-12-23',
            'note' => 'Đổi ghi chú hoàn toàn mới',
        ])
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors(['proposal']);

        // Chỉ đổi delivery_date -> 201 hợp lệ
        $this->withToken($token)->postJson("/api/v1/quotations/{$v1Id}/counter", [
            'unit_price' => 1450000,
            'quantity_kg' => '30.500',
            'delivery_terms' => 'Giao tại bến Xuân Đài',
            'payment_terms' => null,
            'delivery_date' => '2026-12-24',
        ])->assertCreated()->assertJsonPath('data.version_no', 2);
    }

    public function test_database_uq_quote_version_violation_maps_to_409_and_audit_failure_rolls_back_atomically(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-CRAC01', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $v1Id = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');
        $token = $this->issueToken($ctx['trader1']);

        // Mô phỏng lỗi DB 1062 uq_quote_version -> 409
        $injected = false;
        Quotation::creating(static function (Quotation $quotation) use (&$injected): void {
            if (! $injected) {
                $injected = true;
                DB::table('quotations')->insert([
                    'rfq_id' => $quotation->rfq_id,
                    'version_no' => 2,
                    'proposed_by' => $quotation->proposed_by,
                    'proposer_side' => QuotationSide::Buyer->value,
                    'unit_price' => 1390000,
                    'quantity_kg' => '30.000',
                    'valid_until' => now()->addDays(3),
                    'status' => QuotationStatus::Sent->value,
                    'created_at' => now(),
                ]);
            }
        });

        $this->withToken($token)->postJson("/api/v1/quotations/{$v1Id}/counter", [
            'unit_price' => 1380000,
            'quantity_kg' => '30.000',
        ])->assertConflict();

        Quotation::flushEventListeners();
        $this->assertSame('sent', DB::table('quotations')->where('id', $v1Id)->value('status'));
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'quotation.counter')->count());

        // Mô phỏng lỗi audit_logs -> rollback toàn bộ (V1 vẫn sent, RFQ vẫn quoted, không có V2)
        AuditLog::creating(static function (): void {
            throw new RuntimeException('Simulated audit failure');
        });

        $this->withToken($token)->postJson("/api/v1/quotations/{$v1Id}/counter", [
            'unit_price' => 1380000,
            'quantity_kg' => '30.000',
        ])->assertStatus(500);

        $this->assertSame(1, DB::table('quotations')->where('rfq_id', $rfqId)->count());
        $this->assertSame('sent', DB::table('quotations')->where('id', $v1Id)->value('status'));
        $this->assertSame('quoted', DB::table('rfqs')->where('id', $rfqId)->value('status'));
    }

    public function test_counter_rate_limit_returns_429_json_without_accept_header(): void
    {
        config(['rfq.negotiate_rate_limit_max_attempts' => 2]);

        $ctx = $this->createMarketplaceFixture();
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin RL2');
        $l3 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin RL3');

        $r1 = $this->insertRfq('RFQ-20261219-CRL001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $r2 = $this->insertRfq('RFQ-20261219-CRL002', $l2, $ctx['trader1'], RfqStatus::Quoted);
        $r3 = $this->insertRfq('RFQ-20261219-CRL003', $l3, $ctx['trader1'], RfqStatus::Quoted);

        $q1 = $this->insertQuotation($r1, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '20.000');
        $q2 = $this->insertQuotation($r2, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '20.000');
        $q3 = $this->insertQuotation($r3, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '20.000');

        $token = $this->issueToken($ctx['trader1']);
        $payload = ['unit_price' => 1380000, 'quantity_kg' => '20.000'];

        $this->withToken($token)->postJson("/api/v1/quotations/{$q1}/counter", $payload)->assertCreated();
        $this->withToken($token)->postJson("/api/v1/quotations/{$q2}/counter", $payload)->assertCreated();
        $this->withToken($token)->post("/api/v1/quotations/{$q3}/counter", $payload)
            ->assertTooManyRequests()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    /**
     * @return array<string, array{0: QuotationStatus}>
     */
    public static function nonSentQuotationStatusesProvider(): array
    {
        return [
            'countered' => [QuotationStatus::Countered],
            'rejected' => [QuotationStatus::Rejected],
            'expired' => [QuotationStatus::Expired],
            'withdrawn' => [QuotationStatus::Withdrawn],
            'accepted' => [QuotationStatus::Accepted],
        ];
    }

    #[DataProvider('nonSentQuotationStatusesProvider')]
    public function test_counter_rejects_target_quotation_not_in_sent_status(QuotationStatus $nonSentStatus): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-NS'.strtoupper(substr($nonSentStatus->value, 0, 4)), $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);

        $targetId = $this->insertQuotation(
            rfqId: $rfqId,
            versionNo: 1,
            proposedBy: $ctx['farmer1']->id,
            side: QuotationSide::Seller,
            unitPrice: 1450000,
            quantityKg: '30.000',
            status: $nonSentStatus,
        );

        $this->withToken($this->issueToken($ctx['trader1']))
            ->postJson("/api/v1/quotations/{$targetId}/counter", [
                'unit_price' => 1390000,
                'quantity_kg' => '25.000',
            ])
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.quotation_outdated'));

        $this->assertSame(1, DB::table('quotations')->where('rfq_id', $rfqId)->count());
        $this->assertSame($nonSentStatus->value, DB::table('quotations')->where('id', $targetId)->value('status'));
    }

    public function test_state_machine_invariant_only_latest_quotation_remains_sent_across_multi_round_chain(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-INV001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);

        $v1Id = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1500000, '30.000');

        $traderToken = $this->issueToken($ctx['trader1']);
        $farmerToken = $this->issueToken($ctx['farmer1']);

        // V1 (seller) -> V2 (buyer) -> V3 (seller) -> V4 (buyer) -> V5 (seller)
        $v2Id = (int) $this->withToken($traderToken)
            ->postJson("/api/v1/quotations/{$v1Id}/counter", ['unit_price' => 1400000, 'quantity_kg' => '30.000'])
            ->assertCreated()
            ->json('data.id');

        Auth::forgetGuards();
        $v3Id = (int) $this->withToken($farmerToken)
            ->postJson("/api/v1/quotations/{$v2Id}/counter", ['unit_price' => 1460000, 'quantity_kg' => '30.000'])
            ->assertCreated()
            ->json('data.id');

        Auth::forgetGuards();
        $v4Id = (int) $this->withToken($traderToken)
            ->postJson("/api/v1/quotations/{$v3Id}/counter", ['unit_price' => 1420000, 'quantity_kg' => '30.000'])
            ->assertCreated()
            ->json('data.id');

        Auth::forgetGuards();
        $v5Id = (int) $this->withToken($farmerToken)
            ->postJson("/api/v1/quotations/{$v4Id}/counter", ['unit_price' => 1440000, 'quantity_kg' => '30.000'])
            ->assertCreated()
            ->json('data.id');

        // Bất biến máy trạng thái: chỉ duy nhất phiên bản mới nhất (V5) ở trạng thái sent
        $sentIds = DB::table('quotations')
            ->where('rfq_id', $rfqId)
            ->where('status', QuotationStatus::Sent->value)
            ->pluck('id')
            ->all();

        $this->assertSame([$v5Id], $sentIds);

        $counteredIds = DB::table('quotations')
            ->where('rfq_id', $rfqId)
            ->where('status', QuotationStatus::Countered->value)
            ->orderBy('version_no')
            ->pluck('id')
            ->all();

        $this->assertSame([$v1Id, $v2Id, $v3Id, $v4Id], $counteredIds);

        // Cố tình counter bất kỳ phiên bản cũ nào (V1..V4) đều bị chặn 409 quotation_outdated
        foreach ([$v1Id => $traderToken, $v2Id => $farmerToken, $v3Id => $traderToken, $v4Id => $farmerToken] as $oldId => $token) {
            Auth::forgetGuards();
            $this->withToken($token)
                ->postJson("/api/v1/quotations/{$oldId}/counter", ['unit_price' => 1350000, 'quantity_kg' => '25.000'])
                ->assertConflict()
                ->assertJsonPath('message', __('rfq.quotation_outdated'));
        }

        $this->assertSame(5, DB::table('quotations')->where('rfq_id', $rfqId)->count());
    }

    private function insertRfq(
        string $code,
        SupplyListing $listing,
        User $buyer,
        RfqStatus $status,
        ?Carbon $expiresAt = null,
    ): int {
        $now = now();

        return DB::table('rfqs')->insertGetId([
            'code' => $code,
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_farm_id' => $listing->farm_id,
            'species_id' => $listing->species_id,
            'size_grade_id' => $listing->size_grade_id,
            'requested_quantity_kg' => '30.000',
            'target_unit_price' => 1350000,
            'status' => $status->value,
            'sent_at' => $now,
            'expires_at' => $expiresAt ?? $now->copy()->addDays(7),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function insertQuotation(
        int $rfqId,
        int $versionNo,
        int $proposedBy,
        QuotationSide $side,
        int $unitPrice = 1450000,
        string $quantityKg = '30.000',
        ?Carbon $validUntil = null,
        QuotationStatus $status = QuotationStatus::Sent,
        ?string $deliveryTerms = null,
        ?string $paymentTerms = null,
        ?string $deliveryDate = null,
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
            'note' => 'Phiên bản '.$versionNo,
            'valid_until' => $validUntil ?? $now->copy()->addDays(3),
            'status' => $status->value,
            'created_at' => $now,
        ]);
    }

    /**
     * @return array{
     *   area: Area,
     *   species: LobsterSpecies,
     *   sizeGrade: SizeGrade,
     *   farmer1: User,
     *   farmer2: User,
     *   trader1: User,
     *   trader2: User,
     *   farm1: Farm,
     *   farm2: Farm,
     *   listing: SupplyListing
     * }
     */
    private function createMarketplaceFixture(): array
    {
        $this->seed(CatalogSeeder::class);

        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $sizeGrade = SizeGrade::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $farmer1 = $this->createUser(RoleCode::Farmer, 'counter-farmer1@example.test');
        $farmer2 = $this->createUser(RoleCode::Farmer, 'counter-farmer2@example.test');
        $trader1 = $this->createUser(RoleCode::Trader, 'counter-trader1@example.test');
        $trader2 = $this->createUser(RoleCode::Trader, 'counter-trader2@example.test');

        TraderProfile::query()->create([
            'user_id' => $trader1->id,
            'business_name' => 'Vựa hải sản Biển Đông',
            'address' => 'Quy Nhơn, Bình Định',
            'note' => 'Thu mua tôm hùm',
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
            'code' => 'BE-CNT-01',
            'name' => 'Bè bí mật tọa độ',
            'area_id' => $area->id,
            'latitude' => 13.4512345,
            'longitude' => 109.2234567,
        ]);
        $raft->farm_id = $farm1->id;
        $raft->status = RaftStatus::Active;
        $raft->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft->save();

        $listing = $this->createOpenListing($farm1, $area, $species, $sizeGrade, 'Tôm hùm xanh loại 1', $raft->id);

        return [
            'area' => $area,
            'species' => $species,
            'sizeGrade' => $sizeGrade,
            'farmer1' => $farmer1,
            'farmer2' => $farmer2,
            'trader1' => $trader1,
            'trader2' => $trader2,
            'farm1' => $farm1,
            'farm2' => $farm2,
            'listing' => $listing,
        ];
    }

    private function createOpenListing(
        Farm $farm,
        Area $area,
        LobsterSpecies $species,
        SizeGrade $sizeGrade,
        string $title,
        ?int $raftId = null,
    ): SupplyListing {
        $listing = new SupplyListing([
            'raft_id' => $raftId,
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => $title,
            'reference_price' => 1420000,
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now()->subDay();
        $listing->save();

        return $listing;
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
        return $user->createToken('test-counter-token')->plainTextToken;
    }
}
