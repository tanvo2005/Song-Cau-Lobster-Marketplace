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
use App\Models\Raft;
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\TraderProfile;
use App\Models\User;
use App\Services\Rfq\RfqService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RfqRejectCancelApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    public function test_trader_and_farmer_can_reject_latest_quotation_syncing_both_reasons_and_sanitized_audit(): void
    {
        $t0 = Carbon::create(2026, 12, 19, 10, 0, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        $traderToken = $this->issueToken($ctx['trader1']);
        $farmerToken = $this->issueToken($ctx['farmer1']);

        // Nhánh 1: TRADER từ chối V1 của hộ nuôi (RFQ: quoted -> rejected; rfqs.expires_at đã qua nhưng V1 valid_until còn hạn theo Q-S4-11)
        $rfq1Id = $this->insertRfq('RFQ-20261219-REJ001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted, $t0->copy()->subDay());
        $v1Id = $this->insertQuotation($rfq1Id, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1500000, '30.000', $t0->copy()->addDays(2));

        Model::preventLazyLoading(true);
        $rawReason = '   Giá hiện tại cao hơn mức thu mua dự kiến của vựa.   ';
        $expectedReason = 'Giá hiện tại cao hơn mức thu mua dự kiến của vựa.';

        $res1 = $this->withToken($traderToken)->postJson("/api/v1/quotations/{$v1Id}/reject", [
            'reason' => $rawReason,
        ]);

        $res1->assertOk()
            ->assertJsonPath('message', 'Đã từ chối đề xuất báo giá.')
            ->assertJsonPath('data.id', $rfq1Id)
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.close_reason', $expectedReason)
            ->assertJsonPath('data.closed_by_side', 'buyer')
            ->assertJsonPath('data.deadline_at', null)
            ->assertJsonPath('data.turn', null)
            ->assertJsonPath('data.quotations.0.id', $v1Id)
            ->assertJsonPath('data.quotations.0.status', 'rejected')
            ->assertJsonPath('data.quotations.0.reject_reason', $expectedReason);

        $this->assertNotNull($res1->json('data.closed_at'));
        $this->assertArrayNotHasKey('closed_by', (array) $res1->json('data'));

        // Khẳng định DB: quotations.reject_reason === rfqs.close_reason và không còn quotation sent
        $dbRfq1 = DB::table('rfqs')->where('id', $rfq1Id)->first();
        $dbV1 = DB::table('quotations')->where('id', $v1Id)->first();
        $this->assertSame($expectedReason, $dbRfq1->close_reason);
        $this->assertSame($expectedReason, $dbV1->reject_reason);
        $this->assertSame($dbRfq1->close_reason, $dbV1->reject_reason);
        $this->assertSame($ctx['trader1']->id, (int) $dbRfq1->closed_by);
        $this->assertNotNull($dbRfq1->closed_at);
        $this->assertNull($dbRfq1->active_buyer_listing_key);
        $this->assertSame(0, DB::table('quotations')->where('rfq_id', $rfq1Id)->where('status', 'sent')->count());

        // Audit quotation.reject không chứa văn bản lý do tự do
        $audit1 = DB::table('audit_logs')
            ->where('action', 'quotation.reject')
            ->where('entity_type', 'quotation')
            ->where('entity_id', $v1Id)
            ->first();
        $this->assertNotNull($audit1);
        $this->assertSame($ctx['trader1']->id, (int) $audit1->actor_user_id);
        $this->assertStringNotContainsString($expectedReason, (string) $audit1->new_values);
        $this->assertStringNotContainsString($expectedReason, (string) $audit1->old_values);

        // Không lộ liên hệ BR23 / tọa độ bè NFR15 / cột nội bộ
        $rawJson1 = (string) $res1->getContent();
        $this->assertStringNotContainsString($ctx['farmer1']->phone, $rawJson1);
        $this->assertStringNotContainsString($ctx['trader1']->phone, $rawJson1);
        $this->assertStringNotContainsString('13.4512345', $rawJson1);
        $this->assertStringNotContainsString('accepted_rfq_id', $rawJson1);

        // Hộ nuôi xem GET /rfqs và GET /rfqs/{id} đều thấy close_reason, closed_at, closed_by_side, reject_reason
        Auth::forgetGuards();
        $this->withToken($farmerToken)->getJson('/api/v1/rfqs')
            ->assertOk()
            ->assertJsonPath('data.0.close_reason', $expectedReason)
            ->assertJsonPath('data.0.closed_by_side', 'buyer')
            ->assertJsonPath('data.0.latest_quotation.reject_reason', $expectedReason)
            ->assertJsonMissingPath('data.0.closed_by');

        $this->withToken($farmerToken)->getJson("/api/v1/rfqs/{$rfq1Id}")
            ->assertOk()
            ->assertJsonPath('data.close_reason', $expectedReason)
            ->assertJsonPath('data.closed_by_side', 'buyer')
            ->assertJsonPath('data.quotations.0.reject_reason', $expectedReason)
            ->assertJsonMissingPath('data.closed_by');

        // Nhánh 2: FARMER từ chối V2 của thương lái (RFQ: responding -> rejected)
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin REJ2');
        $rfq2Id = $this->insertRfq('RFQ-20261219-REJ002', $l2, $ctx['trader1'], RfqStatus::Responding, $t0->copy()->subDay());
        $this->insertQuotation($rfq2Id, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1500000, '30.000', $t0->copy()->addDays(2), QuotationStatus::Countered);
        $v2Id = $this->insertQuotation($rfq2Id, 2, $ctx['trader1']->id, QuotationSide::Buyer, 1200000, '30.000', $t0->copy()->addDays(2), QuotationStatus::Sent);

        $farmerReason = 'Mức giá đề xuất thấp hơn giá vốn nuôi tại bè.';
        $res2 = $this->withToken($farmerToken)->postJson("/api/v1/quotations/{$v2Id}/reject", [
            'reason' => $farmerReason,
        ]);

        $res2->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.close_reason', $farmerReason)
            ->assertJsonPath('data.closed_by_side', 'seller')
            ->assertJsonPath('data.quotations.1.status', 'rejected')
            ->assertJsonPath('data.quotations.1.reject_reason', $farmerReason);

        $this->assertSame($farmerReason, DB::table('rfqs')->where('id', $rfq2Id)->value('close_reason'));
        $this->assertSame($farmerReason, DB::table('quotations')->where('id', $v2Id)->value('reject_reason'));
        $this->assertSame(0, DB::table('quotations')->where('rfq_id', $rfq2Id)->where('status', 'sent')->count());
    }

    public function test_farmer_can_reject_sent_rfq_before_initial_quotation_with_audit_without_reason_text(): void
    {
        $t0 = Carbon::create(2026, 12, 19, 11, 0, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-RFJ001', $ctx['listing'], $ctx['trader1'], RfqStatus::Sent, $t0->copy()->addDays(3));

        $reason = 'Lô tôm hiện chưa đạt kích cỡ thương lái yêu cầu.';
        Model::preventLazyLoading(true);

        $res = $this->withToken($this->issueToken($ctx['farmer1']))
            ->postJson("/api/v1/rfqs/{$rfqId}/reject", ['reason' => "  {$reason}  "]);

        $res->assertOk()
            ->assertJsonPath('message', 'Đã từ chối yêu cầu báo giá.')
            ->assertJsonPath('data.id', $rfqId)
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.close_reason', $reason)
            ->assertJsonPath('data.closed_by_side', 'seller')
            ->assertJsonPath('data.deadline_at', null)
            ->assertJsonPath('data.turn', null)
            ->assertJsonPath('data.quotations', []);

        $this->assertArrayNotHasKey('closed_by', (array) $res->json('data'));

        $dbRfq = DB::table('rfqs')->where('id', $rfqId)->first();
        $this->assertSame('rejected', $dbRfq->status);
        $this->assertSame($ctx['farmer1']->id, (int) $dbRfq->closed_by);
        $this->assertSame($reason, $dbRfq->close_reason);
        $this->assertNotNull($dbRfq->closed_at);
        $this->assertNull($dbRfq->active_buyer_listing_key);

        $audit = DB::table('audit_logs')
            ->where('action', 'rfq.reject')
            ->where('entity_type', 'rfq')
            ->where('entity_id', $rfqId)
            ->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($reason, (string) $audit->new_values);
    }

    public function test_trader_can_cancel_rfq_in_sent_quoted_and_responding_closing_active_quotation_properly(): void
    {
        $t0 = Carbon::create(2026, 12, 19, 12, 0, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin CAN2');
        $l3 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin CAN3');
        $traderToken = $this->issueToken($ctx['trader1']);

        // Case 1: sent (không truyền lý do / lý do trắng -> null)
        $r1 = $this->insertRfq('RFQ-20261219-CAN001', $ctx['listing'], $ctx['trader1'], RfqStatus::Sent, $t0->copy()->addDays(2));
        $this->withToken($traderToken)->postJson("/api/v1/rfqs/{$r1}/cancel", ['reason' => '   '])
            ->assertOk()
            ->assertJsonPath('message', 'Đã hủy yêu cầu báo giá.')
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.close_reason', null)
            ->assertJsonPath('data.closed_by_side', 'buyer')
            ->assertJsonPath('data.deadline_at', null)
            ->assertJsonPath('data.turn', null)
            ->assertJsonMissingPath('data.closed_by');

        // Case 2: quoted (báo giá sent của hộ nuôi -> đóng thành rejected, reject_reason = null; rfqs.expires_at đã qua nhưng V1 valid_until còn hạn theo Q-S4-11)
        $r2 = $this->insertRfq('RFQ-20261219-CAN002', $l2, $ctx['trader1'], RfqStatus::Quoted, $t0->copy()->subDays(2));
        $q2v1 = $this->insertQuotation($r2, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000', $t0->copy()->addDays(2));

        $cancelReason = 'Đã chốt đủ nguồn hàng từ đơn khác.';
        $this->withToken($traderToken)->postJson("/api/v1/rfqs/{$r2}/cancel", ['reason' => " {$cancelReason} "])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.close_reason', $cancelReason)
            ->assertJsonPath('data.closed_by_side', 'buyer')
            ->assertJsonPath('data.quotations.0.id', $q2v1)
            ->assertJsonPath('data.quotations.0.status', 'rejected')
            ->assertJsonPath('data.quotations.0.reject_reason', null);

        $this->assertSame(0, DB::table('quotations')->where('rfq_id', $r2)->where('status', 'sent')->count());
        $audit2 = DB::table('audit_logs')->where('action', 'rfq.cancel')->where('entity_id', $r2)->first();
        $this->assertNotNull($audit2);
        $this->assertStringNotContainsString($cancelReason, (string) $audit2->new_values);

        // Case 3: responding (báo giá sent của chính thương lái -> đóng thành withdrawn, reject_reason = null)
        $r3 = $this->insertRfq('RFQ-20261219-CAN003', $l3, $ctx['trader1'], RfqStatus::Responding, $t0->copy()->subDays(2));
        $this->insertQuotation($r3, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000', $t0->copy()->addDays(2), QuotationStatus::Countered);
        $q3v2 = $this->insertQuotation($r3, 2, $ctx['trader1']->id, QuotationSide::Buyer, 1380000, '30.000', $t0->copy()->addDays(2), QuotationStatus::Sent);

        $this->withToken($traderToken)->postJson("/api/v1/rfqs/{$r3}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.close_reason', null)
            ->assertJsonPath('data.closed_by_side', 'buyer')
            ->assertJsonPath('data.quotations.0.status', 'countered')
            ->assertJsonPath('data.quotations.1.id', $q3v2)
            ->assertJsonPath('data.quotations.1.status', 'withdrawn')
            ->assertJsonPath('data.quotations.1.reject_reason', null);

        $this->assertSame(0, DB::table('quotations')->where('rfq_id', $r3)->where('status', 'sent')->count());

        // Sau khi hủy, thương lái có thể gửi RFQ mới cho cùng tin đăng (active_buyer_listing_key đã giải phóng)
        $this->withToken($traderToken)->postJson('/api/v1/rfqs', [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '20.000',
        ])->assertCreated();
    }

    public function test_terminal_rfq_leaves_zero_sent_quotations_after_multi_round_chain_and_max_versions_still_allows_reject(): void
    {
        config(['rfq.max_quotation_versions' => 3]);

        $ctx = $this->createMarketplaceFixture();
        $traderToken = $this->issueToken($ctx['trader1']);
        $farmerToken = $this->issueToken($ctx['farmer1']);

        // Chuỗi V1 -> V2 -> V3 (đạt đúng giới hạn 3/3)
        $rfq1 = $this->insertRfq('RFQ-20261219-MAX001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $v1 = $this->insertQuotation($rfq1, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1500000, '30.000');

        $v2 = (int) $this->withToken($traderToken)
            ->postJson("/api/v1/quotations/{$v1}/counter", ['unit_price' => 1400000, 'quantity_kg' => '30.000'])
            ->assertCreated()
            ->json('data.id');

        Auth::forgetGuards();
        $v3 = (int) $this->withToken($farmerToken)
            ->postJson("/api/v1/quotations/{$v2}/counter", ['unit_price' => 1450000, 'quantity_kg' => '30.000'])
            ->assertCreated()
            ->json('data.id');

        // Counter ở V3 (3/3) bị chặn 409, NHƯNG reject V3 VẪN PHẢI THÀNH CÔNG (Q-S4-3)
        Auth::forgetGuards();
        $this->withToken($traderToken)
            ->postJson("/api/v1/quotations/{$v3}/counter", ['unit_price' => 1420000, 'quantity_kg' => '30.000'])
            ->assertConflict();

        $this->withToken($traderToken)
            ->postJson("/api/v1/quotations/{$v3}/reject", ['reason' => 'Hai bên không thống nhất được đơn giá sau 3 vòng.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.quotations.2.status', 'rejected');

        $this->assertSame(0, DB::table('quotations')->where('rfq_id', $rfq1)->where('status', 'sent')->count());
        $this->assertSame(2, DB::table('quotations')->where('rfq_id', $rfq1)->where('status', 'countered')->count());
        $this->assertSame(1, DB::table('quotations')->where('rfq_id', $rfq1)->where('status', 'rejected')->count());
    }

    public function test_q_s4_5c_reject_and_cancel_succeed_even_when_listing_hidden_closed_or_soft_deleted(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin H2');
        $l3 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin H3');

        $r1 = $this->insertRfq('RFQ-20261219-Q5C001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $q1 = $this->insertQuotation($r1, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');
        $r2 = $this->insertRfq('RFQ-20261219-Q5C002', $l2, $ctx['trader1'], RfqStatus::Sent);
        $r3 = $this->insertRfq('RFQ-20261219-Q5C003', $l3, $ctx['trader1'], RfqStatus::Quoted);
        $this->insertQuotation($r3, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');

        // Ẩn tin 1, đóng tin 2, xóa mềm tin 3 và xóa mềm luôn farm1
        DB::table('supply_listings')->where('id', $ctx['listing']->id)->update(['status' => SupplyListingStatus::Hidden->value]);
        DB::table('supply_listings')->where('id', $l2->id)->update(['status' => SupplyListingStatus::Closed->value]);
        DB::table('supply_listings')->where('id', $l3->id)->update(['deleted_at' => now()]);
        DB::table('farms')->where('id', $ctx['farm1']->id)->update(['deleted_at' => now()]);

        $this->withToken($this->issueToken($ctx['trader1']))
            ->postJson("/api/v1/quotations/{$q1}/reject", ['reason' => 'Tin đã ẩn nhưng vẫn từ chối được.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        Auth::forgetGuards();
        $this->withToken($this->issueToken($ctx['farmer1']))
            ->postJson("/api/v1/rfqs/{$r2}/reject", ['reason' => 'Tin đã đóng nhưng vẫn từ chối RFQ được.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        Auth::forgetGuards();
        $this->withToken($this->issueToken($ctx['trader1']))
            ->postJson("/api/v1/rfqs/{$r3}/cancel", ['reason' => 'Hủy khi tin và hộ đã xóa mềm.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    public function test_fixed_409_error_priority_order_for_all_three_endpoints(): void
    {
        $t0 = Carbon::create(2026, 12, 19, 14, 0, 0, 'UTC');
        Carbon::setTestNow($t0);

        $ctx = $this->createMarketplaceFixture();
        $traderToken = $this->issueToken($ctx['trader1']);
        $farmerToken = $this->issueToken($ctx['farmer1']);

        // --- A. POST /quotations/{q}/reject: (i) RFQ kết thúc -> (ii) quotation không sent -> (iii) sai lượt -> (iv) quá hạn ---
        // (i) RFQ đã cancelled dù quotation cũng countered + sai lượt + quá hạn -> thắng (i)
        $rA1 = $this->insertRfq('RFQ-20261219-PR101', $ctx['listing'], $ctx['trader1'], RfqStatus::Cancelled);
        $qA1 = $this->insertQuotation($rA1, 1, $ctx['trader1']->id, QuotationSide::Buyer, 1400000, '30.000', $t0->copy()->subHour(), QuotationStatus::Countered);
        $this->withToken($traderToken)->postJson("/api/v1/quotations/{$qA1}/reject", ['reason' => 'Lý do đủ năm ký tự'])
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.not_in_negotiation'));

        // (ii) RFQ quoted nhưng quotation đã countered (dù sai lượt + quá hạn) -> thắng (ii)
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin PR2');
        $rA2 = $this->insertRfq('RFQ-20261219-PR102', $l2, $ctx['trader1'], RfqStatus::Quoted);
        $qA2 = $this->insertQuotation($rA2, 1, $ctx['trader1']->id, QuotationSide::Buyer, 1400000, '30.000', $t0->copy()->subHour(), QuotationStatus::Countered);
        $this->withToken($traderToken)->postJson("/api/v1/quotations/{$qA2}/reject", ['reason' => 'Lý do đủ năm ký tự'])
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.quotation_outdated'));

        // (iii) RFQ quoted, quotation sent, nhưng bên gửi (FARMER) tự từ chối bản của mình dù cũng quá hạn -> thắng (iii)
        $l3 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin PR3');
        $rA3 = $this->insertRfq('RFQ-20261219-PR103', $l3, $ctx['trader1'], RfqStatus::Quoted);
        $qA3 = $this->insertQuotation($rA3, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1400000, '30.000', $t0->copy()->subMinute(), QuotationStatus::Sent);
        Auth::forgetGuards();
        $this->withToken($farmerToken)->postJson("/api/v1/quotations/{$qA3}/reject", ['reason' => 'Lý do đủ năm ký tự'])
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.not_your_turn'));

        // (iv) Đúng bên nhận (TRADER), đúng trạng thái, đúng lượt, nhưng valid_until <= now (biên bằng) -> thắng (iv)
        Auth::forgetGuards();
        $this->withToken($traderToken)->postJson("/api/v1/quotations/{$qA3}/reject", ['reason' => 'Lý do đủ năm ký tự'])
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.quotation_expired_reject'));

        // --- B. POST /rfqs/{rfq}/reject: (i) không ở sent -> (ii) expires_at <= now ---
        // (i) RFQ ở quoted (dù expires_at cũng đã qua) -> thắng (i)
        Auth::forgetGuards();
        $rB1 = $this->insertRfq('RFQ-20261219-PR201', $l3, $ctx['trader2'], RfqStatus::Quoted, $t0->copy()->subHour());
        $this->withToken($farmerToken)->postJson("/api/v1/rfqs/{$rB1}/reject", ['reason' => 'Lý do đủ năm ký tự'])
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.not_awaiting_initial_response'));

        // (ii) RFQ ở sent nhưng expires_at == now -> thắng (ii)
        $rB2 = $this->insertRfq('RFQ-20261219-PR202', $l2, $ctx['trader2'], RfqStatus::Sent, $t0->copy());
        $this->withToken($farmerToken)->postJson("/api/v1/rfqs/{$rB2}/reject", ['reason' => 'Lý do đủ năm ký tự'])
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.expired_reject'));

        // --- C. POST /rfqs/{rfq}/cancel: (i) đã kết thúc -> (ii) quá hạn theo mốc hiện hành ---
        // (i) RFQ đã accepted (dù expires_at đã qua) -> thắng (i)
        Auth::forgetGuards();
        $rC1 = $this->insertRfq('RFQ-20261219-PR301', $ctx['listing'], $ctx['trader1'], RfqStatus::Accepted, $t0->copy()->subHour());
        $this->withToken($traderToken)->postJson("/api/v1/rfqs/{$rC1}/cancel")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.already_terminal_cancel'));

        // (ii-a) RFQ ở sent và expires_at <= now -> thắng (ii)
        $rC2 = $this->insertRfq('RFQ-20261219-PR302', $ctx['listing'], $ctx['trader2'], RfqStatus::Sent, $t0->copy());
        Auth::forgetGuards();
        $this->withToken($this->issueToken($ctx['trader2']))->postJson("/api/v1/rfqs/{$rC2}/cancel")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.expired_cancel'));

        // (ii-b) RFQ ở quoted, rfqs.expires_at còn hạn nhưng V1 valid_until <= now -> thắng (ii) (Q-S4-11)
        $l4 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin PR4');
        $rC3 = $this->insertRfq('RFQ-20261219-PR303', $l4, $ctx['trader2'], RfqStatus::Quoted, $t0->copy()->addDays(5));
        $this->insertQuotation($rC3, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000', $t0->copy(), QuotationStatus::Sent);
        $this->withToken($this->issueToken($ctx['trader2']))->postJson("/api/v1/rfqs/{$rC3}/cancel")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.expired_cancel'));
    }

    public function test_idor_role_status_and_invalid_id_matrix_without_accept_header(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $customer = $this->createUser(RoleCode::Customer, 's405a-customer@example.test');
        $admin = $this->createUser(RoleCode::Admin, 's405a-admin@example.test');
        $lockedTrader = $this->createUser(RoleCode::Trader, 's405a-locked-trader@example.test', UserStatus::Locked);
        $farmerNoFarm = $this->createUser(RoleCode::Farmer, 's405a-nofarm@example.test');

        $rfqSent = $this->insertRfq('RFQ-20261219-IDOR1', $ctx['listing'], $ctx['trader1'], RfqStatus::Sent);
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin IDOR2');
        $rfqQuoted = $this->insertRfq('RFQ-20261219-IDOR2', $l2, $ctx['trader1'], RfqStatus::Quoted);
        $q1 = $this->insertQuotation($rfqQuoted, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');

        $reasonPayload = ['reason' => 'Lý do kiểm tra phân quyền'];

        // 401 guest (không Accept)
        $this->post("/api/v1/quotations/{$q1}/reject", $reasonPayload)->assertUnauthorized()->assertHeader('Content-Type', 'application/json');
        $this->post("/api/v1/rfqs/{$rfqSent}/reject", $reasonPayload)->assertUnauthorized()->assertHeader('Content-Type', 'application/json');
        $this->post("/api/v1/rfqs/{$rfqSent}/cancel")->assertUnauthorized()->assertHeader('Content-Type', 'application/json');

        // 403 sai vai trò & tài khoản khóa
        foreach ([$customer, $admin, $lockedTrader] as $u) {
            Auth::forgetGuards();
            $tok = $this->issueToken($u);
            $this->withToken($tok)->post("/api/v1/quotations/{$q1}/reject", $reasonPayload)->assertForbidden()->assertHeader('Content-Type', 'application/json');
            $this->withToken($tok)->post("/api/v1/rfqs/{$rfqSent}/reject", $reasonPayload)->assertForbidden()->assertHeader('Content-Type', 'application/json');
            $this->withToken($tok)->post("/api/v1/rfqs/{$rfqSent}/cancel")->assertForbidden()->assertHeader('Content-Type', 'application/json');
        }

        // TRADER gọi /rfqs/{rfq}/reject -> 403; FARMER gọi /rfqs/{rfq}/cancel -> 403
        Auth::forgetGuards();
        $this->withToken($this->issueToken($ctx['trader1']))->post("/api/v1/rfqs/{$rfqSent}/reject", $reasonPayload)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($this->issueToken($ctx['farmer1']))->post("/api/v1/rfqs/{$rfqSent}/cancel")->assertForbidden();

        // 404 người ngoài cuộc cùng vai trò, farmer chưa có hộ, ID sai định dạng
        $outsiderTraderTok = $this->issueToken($ctx['trader2']);
        $outsiderFarmerTok = $this->issueToken($ctx['farmer2']);
        $noFarmTok = $this->issueToken($farmerNoFarm);

        Auth::forgetGuards();
        $this->withToken($outsiderTraderTok)->post("/api/v1/quotations/{$q1}/reject", $reasonPayload)->assertNotFound()->assertJsonPath('message', __('validation.not_found'));
        $this->withToken($outsiderTraderTok)->post("/api/v1/rfqs/{$rfqSent}/cancel")->assertNotFound()->assertJsonPath('message', __('validation.not_found'));

        Auth::forgetGuards();
        $this->withToken($outsiderFarmerTok)->post("/api/v1/quotations/{$q1}/reject", $reasonPayload)->assertNotFound()->assertJsonPath('message', __('validation.not_found'));
        $this->withToken($outsiderFarmerTok)->post("/api/v1/rfqs/{$rfqSent}/reject", $reasonPayload)->assertNotFound()->assertJsonPath('message', __('validation.not_found'));

        Auth::forgetGuards();
        $this->withToken($noFarmTok)->post("/api/v1/quotations/{$q1}/reject", $reasonPayload)->assertNotFound();
        $this->withToken($noFarmTok)->post("/api/v1/rfqs/{$rfqSent}/reject", $reasonPayload)->assertNotFound();

        Auth::forgetGuards();
        $trader1Tok = $this->issueToken($ctx['trader1']);
        foreach (['abc', '0', '-1'] as $badId) {
            $this->withToken($trader1Tok)->post("/api/v1/quotations/{$badId}/reject", $reasonPayload)->assertNotFound()->assertHeader('Content-Type', 'application/json');
            $this->withToken($trader1Tok)->post("/api/v1/rfqs/{$badId}/cancel")->assertNotFound()->assertHeader('Content-Type', 'application/json');
        }
        Auth::forgetGuards();
        $this->withToken($this->issueToken($ctx['farmer1']))->post('/api/v1/rfqs/abc/reject', $reasonPayload)->assertNotFound()->assertHeader('Content-Type', 'application/json');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function invalidRejectReasonProvider(): array
    {
        return [
            'missing' => [[]],
            'null' => [['reason' => null]],
            'whitespace only' => [['reason' => '       ']],
            'too short after trim (4 chars)' => [['reason' => '  abcd  ']],
            'too long (501 chars)' => [['reason' => str_repeat('a', 501)]],
        ];
    }

    #[DataProvider('invalidRejectReasonProvider')]
    public function test_reject_endpoints_validate_reason_with_422_without_accept_header(array $payload): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqSent = $this->insertRfq('RFQ-20261219-VAL1', $ctx['listing'], $ctx['trader1'], RfqStatus::Sent);
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin VAL2');
        $rfqQuoted = $this->insertRfq('RFQ-20261219-VAL2', $l2, $ctx['trader1'], RfqStatus::Quoted);
        $q1 = $this->insertQuotation($rfqQuoted, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');

        $this->withToken($this->issueToken($ctx['trader1']))
            ->post("/api/v1/quotations/{$q1}/reject", $payload)
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors(['reason']);

        Auth::forgetGuards();
        $this->withToken($this->issueToken($ctx['farmer1']))
            ->post("/api/v1/rfqs/{$rfqSent}/reject", $payload)
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors(['reason']);
    }

    public function test_cancel_reason_rejects_over_500_chars_and_accepts_5_and_500_boundaries(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin BND2');
        $r1 = $this->insertRfq('RFQ-20261219-BND1', $ctx['listing'], $ctx['trader1'], RfqStatus::Sent);
        $r2 = $this->insertRfq('RFQ-20261219-BND2', $l2, $ctx['trader1'], RfqStatus::Sent);

        $traderTok = $this->issueToken($ctx['trader1']);

        $this->withToken($traderTok)
            ->post("/api/v1/rfqs/{$r1}/cancel", ['reason' => str_repeat('x', 501)])
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors(['reason']);

        $exact500 = str_repeat('b', 500);
        $this->withToken($traderTok)
            ->postJson("/api/v1/rfqs/{$r1}/cancel", ['reason' => "  {$exact500}  "])
            ->assertOk()
            ->assertJsonPath('data.close_reason', $exact500);

        Auth::forgetGuards();
        $exact5 = '12345';
        $this->withToken($this->issueToken($ctx['farmer1']))
            ->postJson("/api/v1/rfqs/{$r2}/reject", ['reason' => "  {$exact5}  "])
            ->assertOk()
            ->assertJsonPath('data.close_reason', $exact5);
    }

    public function test_audit_failure_rolls_back_atomically_across_all_three_endpoints(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin RB2');
        $l3 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin RB3');

        $r1 = $this->insertRfq('RFQ-20261219-RB001', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $q1 = $this->insertQuotation($r1, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');
        $r2 = $this->insertRfq('RFQ-20261219-RB002', $l2, $ctx['trader1'], RfqStatus::Sent);
        $r3 = $this->insertRfq('RFQ-20261219-RB003', $l3, $ctx['trader1'], RfqStatus::Quoted);
        $q3 = $this->insertQuotation($r3, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000');

        AuditLog::creating(static function (): never {
            throw new RuntimeException('Simulated audit failure');
        });

        try {
            $this->withToken($this->issueToken($ctx['trader1']))
                ->postJson("/api/v1/quotations/{$q1}/reject", ['reason' => 'Thử rollback khi audit lỗi'])
                ->assertStatus(500);

            $this->assertSame('quoted', DB::table('rfqs')->where('id', $r1)->value('status'));
            $this->assertSame('sent', DB::table('quotations')->where('id', $q1)->value('status'));
            $this->assertNull(DB::table('rfqs')->where('id', $r1)->value('close_reason'));

            Auth::forgetGuards();
            $this->withToken($this->issueToken($ctx['farmer1']))
                ->postJson("/api/v1/rfqs/{$r2}/reject", ['reason' => 'Thử rollback khi audit lỗi'])
                ->assertStatus(500);
            $this->assertSame('sent', DB::table('rfqs')->where('id', $r2)->value('status'));

            Auth::forgetGuards();
            $this->withToken($this->issueToken($ctx['trader1']))
                ->postJson("/api/v1/rfqs/{$r3}/cancel", ['reason' => 'Thử rollback khi audit lỗi'])
                ->assertStatus(500);
            $this->assertSame('quoted', DB::table('rfqs')->where('id', $r3)->value('status'));
            $this->assertSame('sent', DB::table('quotations')->where('id', $q3)->value('status'));
        } finally {
            AuditLog::flushEventListeners();
            AuditLog::boot();
        }
    }

    public function test_action_rate_limit_returns_429_json_without_accept_header(): void
    {
        config(['rfq.action_rate_limit_max_attempts' => 2]);

        $ctx = $this->createMarketplaceFixture();
        $l2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin ARL2');
        $l3 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin ARL3');

        $r1 = $this->insertRfq('RFQ-20261219-ARL01', $ctx['listing'], $ctx['trader1'], RfqStatus::Sent);
        $r2 = $this->insertRfq('RFQ-20261219-ARL02', $l2, $ctx['trader1'], RfqStatus::Sent);
        $r3 = $this->insertRfq('RFQ-20261219-ARL03', $l3, $ctx['trader1'], RfqStatus::Sent);

        $token = $this->issueToken($ctx['trader1']);

        $this->withToken($token)->postJson("/api/v1/rfqs/{$r1}/cancel")->assertOk();
        $this->withToken($token)->postJson("/api/v1/rfqs/{$r2}/cancel")->assertOk();
        $this->withToken($token)->post("/api/v1/rfqs/{$r3}/cancel")
            ->assertTooManyRequests()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    public function test_cancel_rfq_logs_error_and_throws_logic_exception_if_negotiating_rfq_lacks_sent_quotation(): void
    {
        $ctx = $this->createMarketplaceFixture();
        // Cố tình tạo trạng thái lệch bất biến trong DB: RFQ đang quoted nhưng chỉ có quotation đã countered (không có bản sent)
        $rfqId = $this->insertRfq('RFQ-20261219-INV99', $ctx['listing'], $ctx['trader1'], RfqStatus::Quoted);
        $this->insertQuotation($rfqId, 1, $ctx['farmer1']->id, QuotationSide::Seller, 1450000, '30.000', null, QuotationStatus::Countered);

        Log::shouldReceive('error')
            ->once()
            ->withArgs(static fn (string $message, array $context): bool => str_contains($message, 'invariant violation') && ($context['rfq_id'] ?? null) === $rfqId);

        /** @var RfqService $rfqService */
        $rfqService = $this->app->make(RfqService::class);

        $this->expectException(LogicException::class);
        $rfqService->cancelRfq($ctx['trader1'], (string) $rfqId, null, '127.0.0.1');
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
    ): int {
        $now = now();

        return DB::table('quotations')->insertGetId([
            'rfq_id' => $rfqId,
            'version_no' => $versionNo,
            'proposed_by' => $proposedBy,
            'proposer_side' => $side->value,
            'unit_price' => $unitPrice,
            'quantity_kg' => $quantityKg,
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

        $farmer1 = $this->createUser(RoleCode::Farmer, 'rc-farmer1@example.test');
        $farmer2 = $this->createUser(RoleCode::Farmer, 'rc-farmer2@example.test');
        $trader1 = $this->createUser(RoleCode::Trader, 'rc-trader1@example.test');
        $trader2 = $this->createUser(RoleCode::Trader, 'rc-trader2@example.test');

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
            'code' => 'BE-RC-01',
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
        return $user->createToken('test-rc-token')->plainTextToken;
    }
}
