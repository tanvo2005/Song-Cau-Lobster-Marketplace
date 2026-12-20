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
use App\Support\VndMoney;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class QuotationConfirmApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    public function test_trader_and_farmer_can_confirm_latest_quotation_returning_exact_agreement_and_sanitized_audit(): void
    {
        $t0 = Carbon::create(2026, 12, 20, 8, 0, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        $traderTok = $this->issueToken($ctx['trader1']);
        $farmerTok = $this->issueToken($ctx['farmer1']);

        // Chiều 1: TRADER confirm V1 của hộ nuôi (Q-S4-11: rfqs.expires_at đã qua nhưng V1 valid_until còn hạn)
        $rfq1Id = $this->insertRfq('RFQ-20261220-CFM001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted, $t0->copy()->subDays(2));
        $v1Id = $this->insertQuotation(
            rfqId: $rfq1Id,
            versionNo: 1,
            proposedBy: $ctx['farmer1']->id,
            side: QuotationSide::Seller,
            unitPrice: 1380000,
            quantityKg: '45.500',
            validUntil: $t0->copy()->addDays(2),
            deliveryTerms: 'Giao sáng sớm tại bến Xuân Đài',
            paymentTerms: 'Chuyển khoản ngoại tuyến sau khi cân thực tế',
            deliveryDate: '2026-12-24',
        );

        Model::preventLazyLoading(true);
        $res1 = $this->withToken($traderTok)->postJson("/api/v1/quotations/{$v1Id}/confirm");

        $expectedTotal1 = VndMoney::calculateRoundedTotal('45.500', 1380000);
        $res1->assertOk()
            ->assertJsonPath('message', 'Chốt thỏa thuận thành công.')
            ->assertJsonPath('data.id', $rfq1Id)
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.display_status', 'accepted')
            ->assertJsonPath('data.is_expired', false)
            ->assertJsonPath('data.turn', null)
            ->assertJsonPath('data.deadline_at', null)
            ->assertJsonPath('data.close_reason', null)
            ->assertJsonPath('data.closed_at', null)
            ->assertJsonPath('data.closed_by_side', null)
            ->assertJsonPath('data.quotations.0.id', $v1Id)
            ->assertJsonPath('data.quotations.0.status', 'accepted')
            ->assertJsonPath('data.agreement.quotation_id', $v1Id)
            ->assertJsonPath('data.agreement.version_no', 1)
            ->assertJsonPath('data.agreement.unit_price', 1380000)
            ->assertJsonPath('data.agreement.quantity_kg', '45.500')
            ->assertJsonPath('data.agreement.estimated_total_vnd', $expectedTotal1)
            ->assertJsonPath('data.agreement.delivery_terms', 'Giao sáng sớm tại bến Xuân Đài')
            ->assertJsonPath('data.agreement.payment_terms', 'Chuyển khoản ngoại tuyến sau khi cân thực tế')
            ->assertJsonPath('data.agreement.delivery_date', '2026-12-24')
            ->assertJsonPath('data.agreement.proposed_by_side', 'seller')
            ->assertJsonPath('data.agreement.confirmed_by_side', 'buyer')
            ->assertJsonPath('data.agreement.confirmed_at', $t0->toISOString());

        // Khẳng định agreement khớp từng trường với dòng quotations accepted trong DB
        $dbQuote1 = DB::table('quotations')->where('id', $v1Id)->first();
        $agreement1 = (array) $res1->json('data.agreement');
        $this->assertSame((int) $dbQuote1->id, $agreement1['quotation_id']);
        $this->assertSame((int) $dbQuote1->version_no, $agreement1['version_no']);
        $this->assertSame((int) $dbQuote1->unit_price, $agreement1['unit_price']);
        $this->assertSame((string) $dbQuote1->quantity_kg, $agreement1['quantity_kg']);
        $this->assertSame($dbQuote1->delivery_terms, $agreement1['delivery_terms']);
        $this->assertSame($dbQuote1->payment_terms, $agreement1['payment_terms']);
        $this->assertSame($dbQuote1->delivery_date, $agreement1['delivery_date']);
        $this->assertSame($dbQuote1->proposer_side, $agreement1['proposed_by_side']);
        $this->assertSame($ctx['trader1']->id, (int) $dbQuote1->responded_by);
        $this->assertSame($rfq1Id, (int) $dbQuote1->accepted_rfq_id);

        // Q1: KHÔNG trừ tồn kho, KHÔNG đổi trạng thái listing, KHÔNG đặt closed_by/closed_at
        $dbListing = DB::table('supply_listings')->where('id', $ctx['listing']->id)->first();
        $this->assertSame('80.000', (string) $dbListing->available_quantity_kg);
        $this->assertSame('open', (string) $dbListing->status);

        $dbRfq1 = DB::table('rfqs')->where('id', $rfq1Id)->first();
        $this->assertSame('accepted', $dbRfq1->status);
        $this->assertNull($dbRfq1->closed_by);
        $this->assertNull($dbRfq1->close_reason);
        $this->assertNull($dbRfq1->closed_at);
        $this->assertNull($dbRfq1->active_buyer_listing_key);

        // Audit quotation.confirm ghi đủ 2 user_id + rfq_status cũ/mới, không lưu văn bản tự do
        $audit1 = DB::table('audit_logs')
            ->where('action', 'quotation.confirm')
            ->where('entity_type', 'quotation')
            ->where('entity_id', $v1Id)
            ->first();
        $this->assertNotNull($audit1);
        $this->assertSame($ctx['trader1']->id, (int) $audit1->actor_user_id);
        $oldVals = json_decode((string) $audit1->old_values, true);
        $newVals = json_decode((string) $audit1->new_values, true);
        $this->assertSame('sent', $oldVals['status'] ?? null);
        $this->assertSame('quoted', $oldVals['rfq_status'] ?? null);
        $this->assertSame('accepted', $newVals['status'] ?? null);
        $this->assertSame('accepted', $newVals['rfq_status'] ?? null);
        $this->assertSame($ctx['farmer1']->id, $newVals['proposed_by'] ?? null);
        $this->assertSame($ctx['trader1']->id, $newVals['responded_by'] ?? null);
        $this->assertSame(1380000, $newVals['unit_price'] ?? null);
        $this->assertSame('45.500', $newVals['quantity_kg'] ?? null);
        $this->assertArrayNotHasKey('delivery_terms', $newVals);
        $this->assertArrayNotHasKey('payment_terms', $newVals);
        $this->assertArrayNotHasKey('note', $newVals);

        // Không lộ liên hệ BR23 (trước S4-06b) hay tọa độ bè NFR15
        $raw1 = (string) $res1->getContent();
        $this->assertStringNotContainsString($ctx['farmer1']->phone, $raw1);
        $this->assertStringNotContainsString($ctx['trader1']->phone, $raw1);
        $this->assertStringNotContainsString($ctx['farm1']->phone, $raw1);
        $this->assertStringNotContainsString('13.4512345', $raw1);
        $this->assertStringNotContainsString('accepted_rfq_id', $raw1);

        // GET /rfqs/{id} trả đúng agreement (và không có estimated_total_vnd ngoài khối agreement)
        $detail = $this->withToken($traderTok)->getJson("/api/v1/rfqs/{$rfq1Id}")->assertOk();
        $detail->assertJsonPath('data.agreement.estimated_total_vnd', $expectedTotal1)
            ->assertJsonMissingPath('data.estimated_total_vnd')
            ->assertJsonMissingPath('data.quotations.0.estimated_total_vnd');

        // Chiều 2: FARMER confirm V2 của thương lái (responding -> accepted)
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin CFM2');
        $rfq2Id = $this->insertRfq('RFQ-20261220-CFM002', $l2, $ctx['trader1'], RfqStatus::Responding, $t0->copy()->subDays(2));
        $this->insertQuotation($rfq2Id, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000', $t0->copy()->addDays(2), QuotationStatus::Countered);
        $v2Id = $this->insertQuotation($rfq2Id, 2, $ctx['trader1']->id, QuotationSide::Buyer, 1400001, '33.333', $t0->copy()->addDays(2), QuotationStatus::Sent);

        Auth::forgetGuards();
        $res2 = $this->withToken($farmerTok)->postJson("/api/v1/quotations/{$v2Id}/confirm");
        $res2->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.agreement.quotation_id', $v2Id)
            ->assertJsonPath('data.agreement.version_no', 2)
            ->assertJsonPath('data.agreement.proposed_by_side', 'buyer')
            ->assertJsonPath('data.agreement.confirmed_by_side', 'seller')
            ->assertJsonPath('data.agreement.estimated_total_vnd', VndMoney::calculateRoundedTotal('33.333', 1400001));

        $this->assertSame(0, DB::table('quotations')->where('rfq_id', $rfq2Id)->where('status', 'sent')->count());
        $this->assertSame(1, DB::table('quotations')->where('rfq_id', $rfq2Id)->where('status', 'accepted')->count());

        // Sau khi accepted, thương lái có thể gửi RFQ mới trên cùng tin đăng
        Auth::forgetGuards();
        $this->withToken($traderTok)->postJson('/api/v1/rfqs', [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '20.000',
        ])->assertCreated();
    }

    public function test_q_s4_3_confirm_still_succeeds_at_max_quotation_versions_and_when_limit_lowered(): void
    {
        config(['rfq.max_quotation_versions' => 3]);

        $ctx = $this->createMarketplaceFixture();
        $traderTok = $this->issueToken($ctx['trader1']);
        $farmerTok = $this->issueToken($ctx['farmer1']);

        $rfqId = $this->insertRfq('RFQ-20261220-MAX01', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $v1 = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1500000, '30.000');

        $v2 = (int) $this->withToken($traderTok)
            ->postJson("/api/v1/quotations/{$v1}/counter", ['unit_price' => 1400000, 'quantity_kg' => '30.000'])
            ->assertCreated()->json('data.id');

        Auth::forgetGuards();
        $v3 = (int) $this->withToken($farmerTok)
            ->postJson("/api/v1/quotations/{$v2}/counter", ['unit_price' => 1440000, 'quantity_kg' => '30.000'])
            ->assertCreated()->json('data.id');

        // Hạ cấu hình thấp hơn số vòng hiện có: counter bị chặn 409, nhưng confirm V3 VẪN 200 OK
        config(['rfq.max_quotation_versions' => 2]);
        Auth::forgetGuards();
        $this->withToken($traderTok)
            ->postJson("/api/v1/quotations/{$v3}/counter", ['unit_price' => 1420000, 'quantity_kg' => '30.000'])
            ->assertConflict();

        $this->withToken($traderTok)
            ->postJson("/api/v1/quotations/{$v3}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.agreement.version_no', 3);
    }

    /**
     * @return array<string, array{0: SupplyListingStatus, 1: int}>
     */
    public static function listingStatusDuringConfirmProvider(): array
    {
        return [
            'open allowed' => [SupplyListingStatus::Open, 200],
            'pending_review allowed' => [SupplyListingStatus::PendingReview, 200],
            'sold_out allowed when stock sufficient' => [SupplyListingStatus::SoldOut, 200],
            'rejected allowed' => [SupplyListingStatus::Rejected, 200],
            'hidden blocked 409' => [SupplyListingStatus::Hidden, 409],
            'closed blocked 409' => [SupplyListingStatus::Closed, 409],
        ];
    }

    #[DataProvider('listingStatusDuringConfirmProvider')]
    public function test_q_s4_5b_listing_status_and_q1a_stock_boundaries_during_confirm(
        SupplyListingStatus $listingStatus,
        int $expectedStatus,
    ): void {
        $ctx = $this->createMarketplaceFixture();
        DB::table('supply_listings')->where('id', $ctx['listing']->id)->update([
            'status' => $listingStatus->value,
            'available_quantity_kg' => '30.000',
        ]);

        $rfqId = $this->insertRfq('RFQ-20261220-LST'.strtoupper(substr($listingStatus->value, 0, 3)), $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        // Biên bằng tồn kho: 30.000 == 30.000
        $v1Id = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');

        $res = $this->withToken($this->issueToken($ctx['trader1']))->postJson("/api/v1/quotations/{$v1Id}/confirm");
        $res->assertStatus($expectedStatus);
        if ($expectedStatus === 409) {
            $res->assertJsonPath('message', __('rfq.listing_unavailable_for_confirm'));
        }
    }

    public function test_q_s4_5b_soft_deleted_listing_or_farm_and_q1a_insufficient_stock_by_001_kg_return_409(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin SD2');
        $l3 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin STK3');

        // Thiếu 0.001 kg (available = 29.999, quotation = 30.000) -> 409 nêu lượng còn lại
        DB::table('supply_listings')->where('id', $l3->id)->update(['available_quantity_kg' => '29.999']);
        $rStock = $this->insertRfq('RFQ-20261220-STK01', $l3, $ctx['trader1'], RfqStatus::Quoted);
        $qStock = $this->insertQuotation($rStock, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');

        $tok = $this->issueToken($ctx['trader1']);
        $this->withToken($tok)->postJson("/api/v1/quotations/{$qStock}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.insufficient_stock_for_confirm', ['available' => '29.999']));

        // Tin xóa mềm -> 409
        $rDelL = $this->insertRfq('RFQ-20261220-SD001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $qDelL = $this->insertQuotation($rDelL, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '20.000');
        DB::table('supply_listings')->where('id', $ctx['listing']->id)->update(['deleted_at' => now()]);
        $this->withToken($tok)->postJson("/api/v1/quotations/{$qDelL}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.listing_unavailable_for_confirm'));

        // Hộ xóa mềm -> 409
        $rDelF = $this->insertRfq('RFQ-20261220-SD002', $l2, $ctx['trader1'], RfqStatus::Quoted);
        $qDelF = $this->insertQuotation($rDelF, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '20.000');
        DB::table('farms')->where('id', $ctx['farm1']->id)->update(['deleted_at' => now()]);
        $this->withToken($tok)->postJson("/api/v1/quotations/{$qDelF}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.listing_unavailable_for_confirm'));
    }

    public function test_fixed_409_error_priority_order_step_by_step(): void
    {
        $t0 = Carbon::create(2026, 12, 20, 10, 0, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        $traderTok = $this->issueToken($ctx['trader1']);
        $farmerTok = $this->issueToken($ctx['farmer1']);

        // Chuẩn bị tin đăng vừa hidden vừa hết tồn kho (0.000) để chắc chắn (i)-(iv) luôn thắng (v)-(vi)
        DB::table('supply_listings')->where('id', $ctx['listing']->id)->update([
            'status' => SupplyListingStatus::Hidden->value,
            'available_quantity_kg' => '0.000',
        ]);

        // (i) RFQ đã cancelled (dù quotation countered + sai lượt + quá hạn + tin hidden + hết tồn) -> thắng (i)
        $r1 = $this->insertRfq('RFQ-20261220-PR001', $ctx['listing'], $ctx['trader1'], RfqStatus::Cancelled);
        $q1 = $this->insertQuotation($r1, 1, $ctx['trader1']->id, QuotationSide::Buyer, 1400000, '30.000', $t0->copy()->subHour(), QuotationStatus::Countered);
        $this->withToken($traderTok)->postJson("/api/v1/quotations/{$q1}/confirm")
            ->assertConflict()->assertJsonPath('message', __('rfq.not_in_negotiation'));

        // (ii) RFQ quoted nhưng quotation đã countered -> thắng (ii)
        $r2 = $this->insertRfq('RFQ-20261220-PR002', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $q2 = $this->insertQuotation($r2, 1, $ctx['trader1']->id, QuotationSide::Buyer, 1400000, '30.000', $t0->copy()->subHour(), QuotationStatus::Countered);
        $this->withToken($traderTok)->postJson("/api/v1/quotations/{$q2}/confirm")
            ->assertConflict()->assertJsonPath('message', __('rfq.quotation_outdated'));

        // (iii) Bên gửi (FARMER) tự confirm bản sent của chính mình dù quá hạn + tin hidden + hết tồn -> thắng (iii)
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin PR2');
        DB::table('supply_listings')->where('id', $l2->id)->update(['status' => SupplyListingStatus::Hidden->value, 'available_quantity_kg' => '0.000']);
        $r3 = $this->insertRfq('RFQ-20261220-PR003', $l2, $ctx['trader1'], RfqStatus::Quoted);
        $q3 = $this->insertQuotation($r3, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1400000, '30.000', $t0->copy(), QuotationStatus::Sent);

        Auth::forgetGuards();
        $this->withToken($farmerTok)->postJson("/api/v1/quotations/{$q3}/confirm")
            ->assertConflict()->assertJsonPath('message', __('rfq.not_your_turn'));

        // (iv) Bên nhận (TRADER), valid_until == now (biên bằng), tin hidden + hết tồn -> thắng (iv)
        Auth::forgetGuards();
        $this->withToken($traderTok)->postJson("/api/v1/quotations/{$q3}/confirm")
            ->assertConflict()->assertJsonPath('message', __('rfq.quotation_expired_confirm'));

        // (v) Còn hạn, tin hidden + hết tồn -> thắng (v)
        DB::table('quotations')->where('id', $q3)->update(['valid_until' => $t0->copy()->addHour()]);
        $this->withToken($traderTok)->postJson("/api/v1/quotations/{$q3}/confirm")
            ->assertConflict()->assertJsonPath('message', __('rfq.listing_unavailable_for_confirm'));

        // (vi) Tin mở lại nhưng tồn kho 0.000 < 30.000 -> thắng (vi)
        DB::table('supply_listings')->where('id', $l2->id)->update(['status' => SupplyListingStatus::Open->value]);
        $this->withToken($traderTok)->postJson("/api/v1/quotations/{$q3}/confirm")
            ->assertConflict()->assertJsonPath('message', __('rfq.insufficient_stock_for_confirm', ['available' => '0.000']));
    }

    public function test_idor_role_status_invalid_id_double_confirm_db_1062_audit_rollback_and_429(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $customer = $this->createUser(RoleCode::Customer, 'cfm-cust@example.test');
        $admin = $this->createUser(RoleCode::Admin, 'cfm-adm@example.test');
        $lockedTrader = $this->createUser(RoleCode::Trader, 'cfm-locked@example.test', UserStatus::Locked);
        $farmerNoFarm = $this->createUser(RoleCode::Farmer, 'cfm-nofarm@example.test');

        $r1 = $this->insertRfq('RFQ-20261220-ID01', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $q1 = $this->insertQuotation($r1, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '20.000');

        // 401 guest không Accept
        $this->post("/api/v1/quotations/{$q1}/confirm")->assertUnauthorized()->assertHeader('Content-Type', 'application/json');

        // 403 CUSTOMER / ADMIN / locked
        foreach ([$customer, $admin, $lockedTrader] as $u) {
            Auth::forgetGuards();
            $this->withToken($this->issueToken($u))->post("/api/v1/quotations/{$q1}/confirm")
                ->assertForbidden()->assertHeader('Content-Type', 'application/json');
        }

        // 404 người ngoài cuộc / farmer chưa có hộ / ID sai
        foreach ([$ctx['trader2'], $ctx['farmer2'], $farmerNoFarm] as $u) {
            Auth::forgetGuards();
            $this->withToken($this->issueToken($u))->post("/api/v1/quotations/{$q1}/confirm")
                ->assertNotFound()->assertJsonPath('message', __('validation.not_found'));
        }
        Auth::forgetGuards();
        $traderTok = $this->issueToken($ctx['trader1']);
        foreach (['abc', '0', '-1'] as $bad) {
            $this->withToken($traderTok)->post("/api/v1/quotations/{$bad}/confirm")
                ->assertNotFound()->assertHeader('Content-Type', 'application/json');
        }

        // DB 1062 uq_quote_one_accepted -> 409 (không 500)
        Quotation::updating(static function (): never {
            $pdo = new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '1' for key 'quotations.uq_quote_one_accepted'");
            $pdo->errorInfo = ['23000', 1062, "Duplicate entry '1' for key 'quotations.uq_quote_one_accepted'"];
            throw new QueryException('mysql', 'update quotations', [], $pdo);
        });
        try {
            $this->withToken($traderTok)->postJson("/api/v1/quotations/{$q1}/confirm")
                ->assertConflict()
                ->assertJsonPath('message', __('rfq.quotation_outdated'));
        } finally {
            Quotation::flushEventListeners();
            Quotation::boot();
        }

        // Audit lỗi -> rollback nguyên tử
        AuditLog::creating(static function (): never {
            throw new RuntimeException('Simulated audit failure');
        });
        try {
            $this->withToken($traderTok)->postJson("/api/v1/quotations/{$q1}/confirm")->assertStatus(500);
            $this->assertSame('quoted', DB::table('rfqs')->where('id', $r1)->value('status'));
            $this->assertSame('sent', DB::table('quotations')->where('id', $q1)->value('status'));
        } finally {
            AuditLog::flushEventListeners();
            AuditLog::boot();
        }

        // Confirm thành công lần 1, bấm đúp lần 2 -> 409
        $this->withToken($traderTok)->postJson("/api/v1/quotations/{$q1}/confirm")->assertOk();
        $this->withToken($traderTok)->postJson("/api/v1/quotations/{$q1}/confirm")->assertConflict();

        // Rate limit 429 không Accept (dùng trader mới chưa tốn lượt rate limit nào)
        config(['rfq.action_rate_limit_max_attempts' => 2]);
        $trader3 = $this->createUser(RoleCode::Trader, 'cfm-rl-trader3@example.test');
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin RL2');
        $r2 = $this->insertRfq('RFQ-20261220-RL02', $l2, $trader3, RfqStatus::Quoted);
        $q2 = $this->insertQuotation($r2, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '20.000');

        Auth::forgetGuards();
        $t3Tok = $this->issueToken($trader3);
        $this->withToken($t3Tok)->postJson("/api/v1/quotations/{$q2}/confirm")->assertOk();
        $this->withToken($t3Tok)->postJson("/api/v1/quotations/{$q2}/confirm")->assertConflict();
        $this->withToken($t3Tok)->post("/api/v1/quotations/{$q2}/confirm")
            ->assertTooManyRequests()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    public function test_confirm_succeeds_at_default_max_version_10_of_10_while_counter_is_blocked(): void
    {
        $t0 = Carbon::create(2026, 12, 20, 9, 0, 0, 'UTC');
        Carbon::setTestNow($t0);

        $this->assertSame(10, (int) config('rfq.max_quotation_versions'));

        $ctx = $this->createMarketplaceFixture();
        $farmerTok = $this->issueToken($ctx['farmer1']);

        $rfqId = $this->insertRfq('RFQ-20261220-V1001', $ctx['listing'], $ctx['trader1'], RfqStatus::Responding, $t0->copy()->subDays(2));
        for ($v = 1; $v <= 9; $v++) {
            $isSeller = ($v % 2) === 1;
            $this->insertQuotation(
                rfqId: $rfqId,
                versionNo: $v,
                proposedBy: $isSeller ? $ctx['farmer1']->id : $ctx['trader1']->id,
                side: $isSeller ? QuotationSide::Seller : QuotationSide::Buyer,
                unitPrice: 1500000 - ($v * 10000),
                quantityKg: '30.000',
                validUntil: $t0->copy()->addDays(2),
                status: QuotationStatus::Countered,
            );
        }

        $v10Id = $this->insertQuotation(
            rfqId: $rfqId,
            versionNo: 10,
            proposedBy: $ctx['trader1']->id,
            side: QuotationSide::Buyer,
            unitPrice: 1410000,
            quantityKg: '30.000',
            validUntil: $t0->copy()->addDays(2),
            status: QuotationStatus::Sent,
        );

        // Đạt 10/10 phiên bản: counter bị chặn 409
        $this->withToken($farmerTok)->postJson("/api/v1/quotations/{$v10Id}/counter", [
            'unit_price' => 1420000,
            'quantity_kg' => '30.000',
        ])->assertConflict()->assertJsonPath('message', __('rfq.max_quotation_versions_reached', ['max' => 10]));

        // Nhưng confirm V10 vẫn thành công 200 OK
        $res = $this->withToken($farmerTok)->postJson("/api/v1/quotations/{$v10Id}/confirm");
        $res->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.agreement.quotation_id', $v10Id)
            ->assertJsonPath('data.agreement.version_no', 10)
            ->assertJsonPath('data.agreement.proposed_by_side', 'buyer')
            ->assertJsonPath('data.agreement.confirmed_by_side', 'seller');

        $dbQuote = DB::table('quotations')->where('id', $v10Id)->first();
        $this->assertNotNull($dbQuote?->responded_at);
        $this->assertSame(
            Carbon::parse((string) $dbQuote->responded_at, 'UTC')->toISOString(),
            $res->json('data.agreement.confirmed_at'),
        );

        // Audit cho chiều FARMER confirm ghi đủ 2 user_id và trạng thái responding -> accepted
        $audit = DB::table('audit_logs')
            ->where('action', 'quotation.confirm')
            ->where('entity_type', 'quotation')
            ->where('entity_id', $v10Id)
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($ctx['farmer1']->id, (int) $audit->actor_user_id);
        $oldVals = json_decode((string) $audit->old_values, true);
        $newVals = json_decode((string) $audit->new_values, true);
        $this->assertSame('responding', $oldVals['rfq_status'] ?? null);
        $this->assertSame('accepted', $newVals['rfq_status'] ?? null);
        $this->assertSame($ctx['trader1']->id, $newVals['proposed_by'] ?? null);
        $this->assertSame($ctx['farmer1']->id, $newVals['responded_by'] ?? null);
    }

    public function test_trader_cannot_self_confirm_own_counter_proposal(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261220-SLF01', $ctx['listing'], $ctx['trader1'], RfqStatus::Responding);
        $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1500000, '30.000', null, QuotationStatus::Countered);
        $v2Id = $this->insertQuotation($rfqId, 2, $ctx['trader1']->id, QuotationSide::Buyer, 1420000, '30.000', null, QuotationStatus::Sent);

        $this->withToken($this->issueToken($ctx['trader1']))
            ->postJson("/api/v1/quotations/{$v2Id}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.not_your_turn'));

        $this->assertSame('responding', DB::table('rfqs')->where('id', $rfqId)->value('status'));
        $this->assertSame('sent', DB::table('quotations')->where('id', $v2Id)->value('status'));
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'quotation.confirm')->count());
    }

    /**
     * @return array<string, array{0: RfqStatus}>
     */
    public static function nonNegotiableRfqStatusProvider(): array
    {
        return [
            'sent' => [RfqStatus::Sent],
            'accepted' => [RfqStatus::Accepted],
            'rejected' => [RfqStatus::Rejected],
            'expired' => [RfqStatus::Expired],
            'cancelled' => [RfqStatus::Cancelled],
        ];
    }

    #[DataProvider('nonNegotiableRfqStatusProvider')]
    public function test_409_priority_i_rfq_not_in_negotiation_precedes_all_other_checks(RfqStatus $rfqStatus): void
    {
        $t0 = Carbon::create(2026, 12, 20, 11, 0, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        DB::table('supply_listings')->where('id', $ctx['listing']->id)->update([
            'status' => SupplyListingStatus::Hidden->value,
            'available_quantity_kg' => '0.000',
        ]);

        $rfqId = $this->insertRfq('RFQ-20261220-P1'.strtoupper(substr($rfqStatus->value, 0, 4)), $ctx['listing'], $ctx['trader1'], $rfqStatus);
        $qId = $this->insertQuotation($rfqId, 1, $ctx['trader1']->id, QuotationSide::Buyer, 1400000, '30.000', $t0->copy()->subHour(), QuotationStatus::Countered);

        $this->withToken($this->issueToken($ctx['trader1']))
            ->postJson("/api/v1/quotations/{$qId}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.not_in_negotiation'));
    }

    /**
     * @return array<string, array{0: QuotationStatus}>
     */
    public static function nonSentQuotationStatusProvider(): array
    {
        return [
            'countered' => [QuotationStatus::Countered],
            'rejected' => [QuotationStatus::Rejected],
            'expired' => [QuotationStatus::Expired],
            'withdrawn' => [QuotationStatus::Withdrawn],
        ];
    }

    #[DataProvider('nonSentQuotationStatusProvider')]
    public function test_409_priority_ii_non_sent_quotation_precedes_turn_expiry_listing_and_stock(QuotationStatus $quotationStatus): void
    {
        $t0 = Carbon::create(2026, 12, 20, 11, 10, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        DB::table('supply_listings')->where('id', $ctx['listing']->id)->update([
            'status' => SupplyListingStatus::Hidden->value,
            'available_quantity_kg' => '0.000',
        ]);

        $rfqId = $this->insertRfq('RFQ-20261220-P2'.strtoupper(substr($quotationStatus->value, 0, 4)), $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $qId = $this->insertQuotation($rfqId, 1, $ctx['trader1']->id, QuotationSide::Buyer, 1400000, '30.000', $t0->copy()->subHour(), $quotationStatus);

        $this->withToken($this->issueToken($ctx['trader1']))
            ->postJson("/api/v1/quotations/{$qId}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.quotation_outdated'));
    }

    public function test_409_priority_iii_wrong_turn_precedes_expiry_listing_and_stock(): void
    {
        $t0 = Carbon::create(2026, 12, 20, 11, 20, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        DB::table('supply_listings')->where('id', $ctx['listing']->id)->update([
            'status' => SupplyListingStatus::Hidden->value,
            'available_quantity_kg' => '0.000',
        ]);

        $rfqId = $this->insertRfq('RFQ-20261220-P3001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $qId = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1400000, '30.000', $t0->copy()->subSecond(), QuotationStatus::Sent);

        $this->withToken($this->issueToken($ctx['farmer1']))
            ->postJson("/api/v1/quotations/{$qId}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.not_your_turn'));
    }

    public function test_409_priority_iv_expired_quotation_precedes_listing_and_stock_and_allows_one_second_before_expiry(): void
    {
        $t0 = Carbon::create(2026, 12, 20, 11, 30, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        $traderTok = $this->issueToken($ctx['trader1']);

        // Biên bằng valid_until == now, đồng thời listing hidden và stock 0.000 -> phải trả lỗi hết hạn (iv)
        DB::table('supply_listings')->where('id', $ctx['listing']->id)->update([
            'status' => SupplyListingStatus::Hidden->value,
            'available_quantity_kg' => '0.000',
        ]);
        $rExp = $this->insertRfq('RFQ-20261220-P4001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $qExp = $this->insertQuotation($rExp, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1400000, '30.000', $t0->copy(), QuotationStatus::Sent);

        $this->withToken($traderTok)->postJson("/api/v1/quotations/{$qExp}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.quotation_expired_confirm'));

        // Biên dương valid_until == now + 1 giây -> vẫn chốt được 200 OK
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin P4 Valid');
        $rOk = $this->insertRfq('RFQ-20261220-P4002', $l2, $ctx['trader1'], RfqStatus::Quoted);
        $qOk = $this->insertQuotation($rOk, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1400000, '30.000', $t0->copy()->addSecond(), QuotationStatus::Sent);

        $this->withToken($traderTok)->postJson("/api/v1/quotations/{$qOk}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');
    }

    public function test_409_priority_v_unavailable_listing_precedes_insufficient_stock(): void
    {
        $t0 = Carbon::create(2026, 12, 20, 11, 40, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        DB::table('supply_listings')->where('id', $ctx['listing']->id)->update([
            'status' => SupplyListingStatus::Closed->value,
            'available_quantity_kg' => '0.000',
        ]);

        $rfqId = $this->insertRfq('RFQ-20261220-P5001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $qId = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1400000, '30.000', $t0->copy()->addHour(), QuotationStatus::Sent);

        $this->withToken($this->issueToken($ctx['trader1']))
            ->postJson("/api/v1/quotations/{$qId}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.listing_unavailable_for_confirm'));
    }

    public function test_409_priority_vi_insufficient_stock_blocks_when_all_prior_checks_pass(): void
    {
        $t0 = Carbon::create(2026, 12, 20, 11, 50, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        DB::table('supply_listings')->where('id', $ctx['listing']->id)->update([
            'status' => SupplyListingStatus::Open->value,
            'available_quantity_kg' => '9.999',
        ]);

        $rfqId = $this->insertRfq('RFQ-20261220-P6001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $qId = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1400000, '10.000', $t0->copy()->addHour(), QuotationStatus::Sent);

        $this->withToken($this->issueToken($ctx['trader1']))
            ->postJson("/api/v1/quotations/{$qId}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.insufficient_stock_for_confirm', ['available' => '9.999']));
    }

    public function test_additional_idor_cases_pending_account_locked_farmer_nonexistent_id_no_contact_leak_and_no_duplicate_audit(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $pendingTrader = $this->createUser(RoleCode::Trader, 'cfm-pending-trader@example.test', UserStatus::Pending);
        $pendingFarmer = $this->createUser(RoleCode::Farmer, 'cfm-pending-farmer@example.test', UserStatus::Pending);
        $lockedFarmer = $this->createUser(RoleCode::Farmer, 'cfm-locked-farmer@example.test', UserStatus::Locked);

        $rfqId = $this->insertRfq('RFQ-20261220-ID02', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $qId = $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '20.000');

        foreach ([$pendingTrader, $pendingFarmer, $lockedFarmer] as $u) {
            Auth::forgetGuards();
            $this->withToken($this->issueToken($u))->post("/api/v1/quotations/{$qId}/confirm")
                ->assertForbidden()
                ->assertHeader('Content-Type', 'application/json');
        }

        // ID số nguyên dương không tồn tại -> 404 JSON không Accept
        Auth::forgetGuards();
        $traderTok = $this->issueToken($ctx['trader1']);
        $this->withToken($traderTok)->post('/api/v1/quotations/999999/confirm')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', __('validation.not_found'));

        // Chốt lần 1 thành công, không lộ email hay địa chỉ của cả 2 bên; bấm đúp không sinh thêm audit
        $res = $this->withToken($traderTok)->postJson("/api/v1/quotations/{$qId}/confirm")->assertOk();
        $rawConfirm = (string) $res->getContent();
        $detail = $this->withToken($traderTok)->getJson("/api/v1/rfqs/{$rfqId}")->assertOk();
        $rawDetail = (string) $detail->getContent();

        foreach ([$rawConfirm, $rawDetail] as $payload) {
            $this->assertStringNotContainsString($ctx['farmer1']->email, $payload);
            $this->assertStringNotContainsString($ctx['trader1']->email, $payload);
            $this->assertStringNotContainsString('Số 10 Xuân Đài, Sông Cầu', $payload);
            $this->assertStringNotContainsString('Quy Nhơn, Bình Định', $payload);
        }

        $this->withToken($traderTok)->postJson("/api/v1/quotations/{$qId}/confirm")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.not_in_negotiation'));

        $this->assertSame(
            1,
            DB::table('audit_logs')
                ->where('action', 'quotation.confirm')
                ->where('entity_type', 'quotation')
                ->where('entity_id', $qId)
                ->count(),
        );
    }

    private function insertRfq(string $code, SupplyListing $listing, User $buyer, RfqStatus $status, ?Carbon $expiresAt = null): int
    {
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
     * @return array{area: Area, species: LobsterSpecies, sizeGrade: SizeGrade, farmer1: User, farmer2: User, trader1: User, trader2: User, farm1: Farm, farm2: Farm, listing: SupplyListing}
     */
    private function createMarketplaceFixture(): array
    {
        $this->seed(CatalogSeeder::class);

        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $sizeGrade = SizeGrade::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $farmer1 = $this->createUser(RoleCode::Farmer, 'cfm-farmer1@example.test');
        $farmer2 = $this->createUser(RoleCode::Farmer, 'cfm-farmer2@example.test');
        $trader1 = $this->createUser(RoleCode::Trader, 'cfm-trader1@example.test');
        $trader2 = $this->createUser(RoleCode::Trader, 'cfm-trader2@example.test');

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
            'code' => 'BE-CFM-01',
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

        return compact('area', 'species', 'sizeGrade', 'farmer1', 'farmer2', 'trader1', 'trader2', 'farm1', 'farm2', 'listing');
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
        return $user->createToken('test-cfm-token')->plainTextToken;
    }
}
