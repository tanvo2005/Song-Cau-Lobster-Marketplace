<?php

declare(strict_types=1);

namespace Tests\Feature\Rfq;

use App\Data\Rfq\SubmitQuotationData;
use App\Enums\FarmVerificationStatus;
use App\Enums\QuotationSide;
use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleCode;
use App\Enums\SupplyListingStatus;
use App\Enums\UserStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Farm;
use App\Models\LobsterSpecies;
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Rfq\QuotationService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class ExpireStaleRfqsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    public function test_group_1_expires_sent_rfqs_at_exact_boundary_is_idempotent_and_records_trigger_audit(): void
    {
        $now = Carbon::create(2026, 12, 19, 12, 0, 0, 'UTC');
        Carbon::setTestNow($now);

        $ctx = $this->createFixture();
        $l2 = $this->createListing($ctx['farm'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin G1-2');
        $l3 = $this->createListing($ctx['farm'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin G1-3');

        // Hết hạn trước now, hết hạn ĐÚNG biên == now, và còn hạn 1 giây sau now
        $pastRfq = $this->insertRfq('RFQ-20261219-EXP001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent, $now->copy()->subMinute());
        $exactBoundaryRfq = $this->insertRfq('RFQ-20261219-EXP002', $l2, $ctx['trader'], RfqStatus::Sent, $now->copy());
        $futureRfq = $this->insertRfq('RFQ-20261219-EXP003', $l3, $ctx['trader'], RfqStatus::Sent, $now->copy()->addSecond());

        // Chạy lần 1 với mặc định trigger=command
        $exitCode = Artisan::call('rfq:expire-stale');
        $this->assertSame(Command::SUCCESS, $exitCode);

        foreach ([$pastRfq, $exactBoundaryRfq] as $id) {
            $row = DB::table('rfqs')->where('id', $id)->first();
            $this->assertSame('expired', $row->status);
            $this->assertNull($row->closed_by);
            $this->assertNull($row->close_reason);
            $this->assertNotNull($row->closed_at);
            $this->assertNull($row->active_buyer_listing_key);

            $audit = DB::table('audit_logs')
                ->where('action', 'rfq.expire')
                ->where('entity_type', 'rfq')
                ->where('entity_id', $id)
                ->first();
            $this->assertNotNull($audit);
            $this->assertNull($audit->actor_user_id);
            $this->assertNull($audit->ip_address);
            $newValues = json_decode((string) $audit->new_values, true);
            $this->assertSame('expired', $newValues['status'] ?? null);
            $this->assertSame('command', $newValues['trigger'] ?? null);
        }

        // RFQ còn hạn 1 giây vẫn nguyên trạng
        $this->assertSame('sent', DB::table('rfqs')->where('id', $futureRfq)->value('status'));
        $this->assertNull(DB::table('rfqs')->where('id', $futureRfq)->value('closed_at'));

        $firstClosedAt = DB::table('rfqs')->where('id', $pastRfq)->value('closed_at');
        $auditCountAfterFirstRun = DB::table('audit_logs')->where('action', 'rfq.expire')->count();
        $this->assertSame(2, $auditCountAfterFirstRun);

        // Chạy lần 2 (idempotent): không ghi đè closed_at, không tạo thêm audit_logs
        Carbon::setTestNow($now->copy()->addSeconds(10));
        // Lùi futureRfq thêm để không hết hạn ở lần 2
        DB::table('rfqs')->where('id', $futureRfq)->update(['expires_at' => $now->copy()->addMinutes(5)]);

        $this->assertSame(Command::SUCCESS, Artisan::call('rfq:expire-stale'));
        $this->assertSame($firstClosedAt, DB::table('rfqs')->where('id', $pastRfq)->value('closed_at'));
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'rfq.expire')->count());

        // Thương lái có thể tạo RFQ mới trên cùng tin đăng sau khi RFQ cũ đã expired (active_buyer_listing_key = NULL)
        $this->withToken($ctx['trader']->createToken('t')->plainTextToken)
            ->postJson('/api/v1/rfqs', [
                'listing_id' => $ctx['listing']->id,
                'requested_quantity_kg' => '20.000',
            ])
            ->assertCreated();
    }

    public function test_group_2_obeys_q_s4_11_expires_quotation_and_rfq_recording_both_audits_with_schedule_trigger(): void
    {
        $now = Carbon::create(2026, 12, 19, 13, 0, 0, 'UTC');
        Carbon::setTestNow($now);

        $ctx = $this->createFixture();
        $l2 = $this->createListing($ctx['farm'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin G2-2');
        $l3 = $this->createListing($ctx['farm'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin G2-3');

        // Case A (Q-S4-11): rfqs.expires_at ĐÃ QUA từ lâu nhưng quotation V1 valid_until CÒN HẠN -> KHÔNG được hết hạn!
        $rfqValid = $this->insertRfq('RFQ-20261219-Q11A', $ctx['listing'], $ctx['trader'], RfqStatus::Quoted, $now->copy()->subDays(3));
        $qValid = $this->insertQuotation($rfqValid, 1, $ctx['farmer']->id, QuotationSide::Seller, $now->copy()->addHour());

        // Case B (Q-S4-11): rfqs.expires_at CÒN HẠN 5 ngày nhưng quotation V1 valid_until ĐÚNG BIÊN == now -> PHẢI hết hạn cả 2!
        $rfqStaleQuoted = $this->insertRfq('RFQ-20261219-Q11B', $l2, $ctx['trader'], RfqStatus::Quoted, $now->copy()->addDays(5));
        $qStale1 = $this->insertQuotation($rfqStaleQuoted, 1, $ctx['farmer']->id, QuotationSide::Seller, $now->copy());

        // Case C: RFQ responding (V1 countered, V2 buyer sent quá hạn) -> hết hạn V2 và RFQ
        $rfqStaleResp = $this->insertRfq('RFQ-20261219-Q11C', $l3, $ctx['trader'], RfqStatus::Responding, $now->copy()->addDays(5));
        $this->insertQuotation($rfqStaleResp, 1, $ctx['farmer']->id, QuotationSide::Seller, $now->copy()->subDays(2), QuotationStatus::Countered);
        $qStale2 = $this->insertQuotation($rfqStaleResp, 2, $ctx['trader']->id, QuotationSide::Buyer, $now->copy()->subMinute(), QuotationStatus::Sent);

        $exitCode = Artisan::call('rfq:expire-stale', ['--trigger' => 'schedule']);
        $this->assertSame(Command::SUCCESS, $exitCode);

        // Case A giữ nguyên quoted/sent
        $this->assertSame('quoted', DB::table('rfqs')->where('id', $rfqValid)->value('status'));
        $this->assertSame('sent', DB::table('quotations')->where('id', $qValid)->value('status'));

        // Case B & C hết hạn cả quotation và rfq, closed_by = NULL, 0 quotation sent, ghi CẢ 2 audit với trigger=schedule
        foreach ([[$rfqStaleQuoted, $qStale1], [$rfqStaleResp, $qStale2]] as [$rfqId, $qId]) {
            $rfqRow = DB::table('rfqs')->where('id', $rfqId)->first();
            $qRow = DB::table('quotations')->where('id', $qId)->first();

            $this->assertSame('expired', $rfqRow->status);
            $this->assertNull($rfqRow->closed_by);
            $this->assertNotNull($rfqRow->closed_at);
            $this->assertSame('expired', $qRow->status);
            $this->assertNull($qRow->responded_by);
            $this->assertNotNull($qRow->responded_at);
            $this->assertSame(0, DB::table('quotations')->where('rfq_id', $rfqId)->where('status', 'sent')->count());

            $qAudit = DB::table('audit_logs')
                ->where('action', 'quotation.expire')
                ->where('entity_type', 'quotation')
                ->where('entity_id', $qId)
                ->first();
            $this->assertNotNull($qAudit);
            $this->assertNull($qAudit->actor_user_id);
            $this->assertSame('schedule', json_decode((string) $qAudit->new_values, true)['trigger'] ?? null);

            $rAudit = DB::table('audit_logs')
                ->where('action', 'rfq.expire')
                ->where('entity_type', 'rfq')
                ->where('entity_id', $rfqId)
                ->first();
            $this->assertNotNull($rAudit);
            $this->assertNull($rAudit->actor_user_id);
            $this->assertSame('schedule', json_decode((string) $rAudit->new_values, true)['trigger'] ?? null);
        }
    }

    public function test_skips_terminal_rfqs_and_expires_even_when_listing_hidden_closed_or_soft_deleted(): void
    {
        $now = Carbon::create(2026, 12, 19, 14, 0, 0, 'UTC');
        Carbon::setTestNow($now);

        $ctx = $this->createFixture();
        $l2 = $this->createListing($ctx['farm'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin T2');
        $l3 = $this->createListing($ctx['farm'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin T3');
        $l4 = $this->createListing($ctx['farm'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin T4');

        // Terminal RFQs với expires_at quá khứ -> tuyệt đối không chạm
        $acceptedRfq = $this->insertRfq('RFQ-20261219-TRM1', $ctx['listing'], $ctx['trader'], RfqStatus::Accepted, $now->copy()->subDay());
        $rejectedRfq = $this->insertRfq('RFQ-20261219-TRM2', $l2, $ctx['trader'], RfqStatus::Rejected, $now->copy()->subDay());
        $cancelledRfq = $this->insertRfq('RFQ-20261219-TRM3', $l3, $ctx['trader'], RfqStatus::Cancelled, $now->copy()->subDay());

        // Q-S4-5(c): tin hidden + xóa mềm farm vẫn cho phép hết hạn
        $hiddenStaleRfq = $this->insertRfq('RFQ-20261219-Q5CE', $l4, $ctx['trader'], RfqStatus::Sent, $now->copy()->subMinute());
        DB::table('supply_listings')->where('id', $l4->id)->update(['status' => SupplyListingStatus::Hidden->value, 'deleted_at' => $now]);
        DB::table('farms')->where('id', $ctx['farm']->id)->update(['deleted_at' => $now]);

        $this->assertSame(Command::SUCCESS, Artisan::call('rfq:expire-stale'));

        $this->assertSame('accepted', DB::table('rfqs')->where('id', $acceptedRfq)->value('status'));
        $this->assertSame('rejected', DB::table('rfqs')->where('id', $rejectedRfq)->value('status'));
        $this->assertSame('cancelled', DB::table('rfqs')->where('id', $cancelledRfq)->value('status'));
        $this->assertSame('expired', DB::table('rfqs')->where('id', $hiddenStaleRfq)->value('status'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'rfq.expire')->count());
    }

    public function test_unswept_overdue_rfq_shows_is_expired_display_status_null_turn_and_keeps_past_deadline_at(): void
    {
        $now = Carbon::create(2026, 12, 19, 15, 0, 0, 'UTC');
        Carbon::setTestNow($now);

        $ctx = $this->createFixture();
        $l2 = $this->createListing($ctx['farm'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin UI2');
        $pastDeadline = $now->copy()->subMinutes(3);

        // Chưa chạy cron: RFQ ở sent nhưng expires_at đã qua 3 phút
        $overdueSentId = $this->insertRfq('RFQ-20261219-UIOV1', $ctx['listing'], $ctx['trader'], RfqStatus::Sent, $pastDeadline);
        // Chưa chạy cron: RFQ ở quoted nhưng V1 valid_until đã qua 3 phút
        $overdueQuotedId = $this->insertRfq('RFQ-20261219-UIOV2', $l2, $ctx['trader'], RfqStatus::Quoted, $now->copy()->addDays(4));
        $this->insertQuotation($overdueQuotedId, 1, $ctx['farmer']->id, QuotationSide::Seller, $pastDeadline);

        $token = $ctx['trader']->createToken('t')->plainTextToken;
        Model::preventLazyLoading(true);

        // Danh sách GET /api/v1/rfqs: status giữ thật trong DB, is_expired = true, display_status = expired, turn = null, deadline_at giữ mốc đã qua
        $listRes = $this->withToken($token)->getJson('/api/v1/rfqs')->assertOk();
        $itemsById = collect((array) $listRes->json('data'))->keyBy('id');

        $this->assertSame('sent', $itemsById[$overdueSentId]['status']);
        $this->assertTrue($itemsById[$overdueSentId]['is_expired']);
        $this->assertSame('expired', $itemsById[$overdueSentId]['display_status']);
        $this->assertNull($itemsById[$overdueSentId]['turn']);
        $this->assertSame($pastDeadline->toISOString(), $itemsById[$overdueSentId]['deadline_at']);

        $this->assertSame('quoted', $itemsById[$overdueQuotedId]['status']);
        $this->assertTrue($itemsById[$overdueQuotedId]['is_expired']);
        $this->assertSame('expired', $itemsById[$overdueQuotedId]['display_status']);
        $this->assertNull($itemsById[$overdueQuotedId]['turn']);
        $this->assertSame($pastDeadline->toISOString(), $itemsById[$overdueQuotedId]['deadline_at']);

        // Chi tiết GET /api/v1/rfqs/{rfq} khớp hoàn toàn
        $this->withToken($token)->getJson("/api/v1/rfqs/{$overdueQuotedId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'quoted')
            ->assertJsonPath('data.is_expired', true)
            ->assertJsonPath('data.display_status', 'expired')
            ->assertJsonPath('data.turn', null)
            ->assertJsonPath('data.deadline_at', $pastDeadline->toISOString());

        // Bộ lọc ?status=expired lọc theo giá trị THẬT trong DB (chưa gồm bản ghi quá hạn chưa quét)
        $this->withToken($token)->getJson('/api/v1/rfqs?status=expired')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Sau khi chạy cron: ?status=expired trả đủ 2 bản ghi, deadline_at = null, closed_at != null, closed_by_side = null
        $this->assertSame(Command::SUCCESS, Artisan::call('rfq:expire-stale'));

        $afterRes = $this->withToken($token)->getJson('/api/v1/rfqs?status=expired')->assertOk();
        $afterRes->assertJsonCount(2, 'data');
        foreach ((array) $afterRes->json('data') as $row) {
            $this->assertSame('expired', $row['status']);
            $this->assertSame('expired', $row['display_status']);
            $this->assertTrue($row['is_expired']);
            $this->assertNull($row['turn']);
            $this->assertNull($row['deadline_at']);
            $this->assertNotNull($row['closed_at']);
            $this->assertNull($row['closed_by_side']);
        }
    }

    public function test_processes_large_batch_of_250_stale_rfqs_across_chunk_by_id(): void
    {
        $now = Carbon::create(2026, 12, 19, 16, 0, 0, 'UTC');
        Carbon::setTestNow($now);

        $ctx = $this->createFixture();
        $past = $now->copy()->subMinutes(5);

        // Chèn 250 RFQ quá hạn (150 Nhóm 1 + 100 Nhóm 2) trên các listing khác nhau
        $listingIds = [];
        for ($i = 1; $i <= 250; $i++) {
            $listingIds[] = DB::table('supply_listings')->insertGetId([
                'farm_id' => $ctx['farm']->id,
                'area_id' => $ctx['area']->id,
                'species_id' => $ctx['species']->id,
                'size_grade_id' => $ctx['sizeGrade']->id,
                'title' => "Batch Listing {$i}",
                'expected_quantity_kg' => '50.000',
                'available_quantity_kg' => '50.000',
                'status' => SupplyListingStatus::Open->value,
                'published_at' => $now->copy()->subDay(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        for ($i = 0; $i < 250; $i++) {
            $isGroup2 = $i >= 150;
            $rfqId = DB::table('rfqs')->insertGetId([
                'code' => sprintf('RFQ-20261219-B%05d', $i + 1),
                'listing_id' => $listingIds[$i],
                'buyer_id' => $ctx['trader']->id,
                'seller_farm_id' => $ctx['farm']->id,
                'species_id' => $ctx['species']->id,
                'size_grade_id' => $ctx['sizeGrade']->id,
                'requested_quantity_kg' => '10.000',
                'status' => $isGroup2 ? RfqStatus::Quoted->value : RfqStatus::Sent->value,
                'sent_at' => $now->copy()->subDays(8),
                'expires_at' => $isGroup2 ? $now->copy()->addDays(2) : $past,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($isGroup2) {
                DB::table('quotations')->insert([
                    'rfq_id' => $rfqId,
                    'version_no' => 1,
                    'proposed_by' => $ctx['farmer']->id,
                    'proposer_side' => QuotationSide::Seller->value,
                    'unit_price' => 1400000,
                    'quantity_kg' => '10.000',
                    'valid_until' => $past,
                    'status' => QuotationStatus::Sent->value,
                    'created_at' => $now->copy()->subDays(4),
                ]);
            }
        }

        $exitCode = Artisan::call('rfq:expire-stale');
        $this->assertSame(Command::SUCCESS, $exitCode);

        $this->assertSame(250, DB::table('rfqs')->where('status', 'expired')->count());
        $this->assertSame(100, DB::table('quotations')->where('status', 'expired')->count());
        $this->assertSame(0, DB::table('quotations')->where('status', 'sent')->count());
        $this->assertSame(250, DB::table('audit_logs')->where('action', 'rfq.expire')->count());
        $this->assertSame(100, DB::table('audit_logs')->where('action', 'quotation.expire')->count());
    }

    public function test_isolates_single_rfq_failure_rolls_back_only_that_rfq_logs_error_and_returns_failure_exit_code(): void
    {
        $now = Carbon::create(2026, 12, 19, 17, 0, 0, 'UTC');
        Carbon::setTestNow($now);

        $ctx = $this->createFixture();
        $l2 = $this->createListing($ctx['farm'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin ERR2');

        $rfqFail = $this->insertRfq('RFQ-20261219-ERR01', $ctx['listing'], $ctx['trader'], RfqStatus::Sent, $now->copy()->subMinute());
        $rfqOk = $this->insertRfq('RFQ-20261219-ERR02', $l2, $ctx['trader'], RfqStatus::Sent, $now->copy()->subMinute());

        Log::shouldReceive('error')
            ->once()
            ->withArgs(static fn (string $message, array $context): bool => ($context['rfq_id'] ?? null) === $rfqFail && ! array_key_exists('note', $context));

        AuditLog::creating(static function (AuditLog $log) use ($rfqFail): void {
            if ($log->entity_id === $rfqFail) {
                throw new RuntimeException('Simulated audit write failure');
            }
        });

        try {
            $exitCode = Artisan::call('rfq:expire-stale');
            $this->assertSame(Command::FAILURE, $exitCode);
        } finally {
            AuditLog::flushEventListeners();
            AuditLog::boot();
        }

        // RFQ lỗi rollback giữ nguyên sent; RFQ còn lại vẫn hết hạn bình thường
        $this->assertSame('sent', DB::table('rfqs')->where('id', $rfqFail)->value('status'));
        $this->assertNull(DB::table('rfqs')->where('id', $rfqFail)->value('closed_at'));
        $this->assertSame('expired', DB::table('rfqs')->where('id', $rfqOk)->value('status'));
        $this->assertNotNull(DB::table('rfqs')->where('id', $rfqOk)->value('closed_at'));
    }

    public function test_contention_between_sent_expiry_and_initial_quotation_preserves_valid_outcomes(): void
    {
        $now = Carbon::create(2026, 12, 19, 18, 0, 0, 'UTC');
        Carbon::setTestNow($now);

        $ctx = $this->createFixture();
        $l2 = $this->createListing($ctx['farm'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin CONT2');
        /** @var QuotationService $quotationService */
        $quotationService = $this->app->make(QuotationService::class);

        // Nhánh 1: V1 gửi kịp 1 giây trước hạn -> RFQ chuyển quoted với valid_until mới (+3 ngày); lệnh chạy sau đó 2 giây PHẢI bỏ qua (không làm hết hạn)
        $rfqV1First = $this->insertRfq('RFQ-20261219-CTN01', $ctx['listing'], $ctx['trader'], RfqStatus::Sent, $now->copy()->addSecond());
        $v1 = $quotationService->submitInitialQuotation(
            farmer: $ctx['farmer'],
            rawRfqId: (string) $rfqV1First,
            data: new SubmitQuotationData(1450000, '20.000', null, null, null, null),
            ipAddress: '127.0.0.1',
        );

        Carbon::setTestNow($now->copy()->addSeconds(2));
        $this->assertSame(Command::SUCCESS, Artisan::call('rfq:expire-stale'));
        $this->assertSame('quoted', DB::table('rfqs')->where('id', $rfqV1First)->value('status'));
        $this->assertSame('sent', DB::table('quotations')->where('id', $v1->id)->value('status'));

        // Nhánh 2: RFQ ở sent đã quá hạn, lệnh chạy hết hạn trước -> hộ nuôi gửi V1 nhận 409 và không tạo báo giá
        $rfqExpireFirst = $this->insertRfq('RFQ-20261219-CTN02', $l2, $ctx['trader'], RfqStatus::Sent, $now->copy()->subSecond());
        $this->assertSame(Command::SUCCESS, Artisan::call('rfq:expire-stale'));
        $this->assertSame('expired', DB::table('rfqs')->where('id', $rfqExpireFirst)->value('status'));

        $this->expectException(BusinessConflictException::class);
        try {
            $quotationService->submitInitialQuotation(
                farmer: $ctx['farmer'],
                rawRfqId: (string) $rfqExpireFirst,
                data: new SubmitQuotationData(1450000, '20.000', null, null, null, null),
                ipAddress: '127.0.0.1',
            );
        } finally {
            $this->assertSame(0, DB::table('quotations')->where('rfq_id', $rfqExpireFirst)->count());
        }
    }

    public function test_schedule_list_registers_rfq_expire_stale_every_five_minutes(): void
    {
        $exitCode = Artisan::call('schedule:list');
        $output = Artisan::output();

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('rfq:expire-stale', $output);
        $this->assertStringContainsString('*/5 * * * *', $output);
    }

    private function insertRfq(string $code, SupplyListing $listing, User $buyer, RfqStatus $status, Carbon $expiresAt): int
    {
        $now = now();

        return DB::table('rfqs')->insertGetId([
            'code' => $code,
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_farm_id' => $listing->farm_id,
            'species_id' => $listing->species_id,
            'size_grade_id' => $listing->size_grade_id,
            'requested_quantity_kg' => '20.000',
            'status' => $status->value,
            'sent_at' => $now->copy()->subDays(7),
            'expires_at' => $expiresAt,
            'note' => 'Ghi chú nội bộ không được vào log',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function insertQuotation(
        int $rfqId,
        int $versionNo,
        int $proposedBy,
        QuotationSide $side,
        Carbon $validUntil,
        QuotationStatus $status = QuotationStatus::Sent,
    ): int {
        return DB::table('quotations')->insertGetId([
            'rfq_id' => $rfqId,
            'version_no' => $versionNo,
            'proposed_by' => $proposedBy,
            'proposer_side' => $side->value,
            'unit_price' => 1450000,
            'quantity_kg' => '20.000',
            'valid_until' => $validUntil,
            'status' => $status->value,
            'created_at' => now()->subDays(3),
        ]);
    }

    /**
     * @return array{area: Area, species: LobsterSpecies, sizeGrade: SizeGrade, farmer: User, trader: User, farm: Farm, listing: SupplyListing}
     */
    private function createFixture(): array
    {
        $this->seed(CatalogSeeder::class);

        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $sizeGrade = SizeGrade::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $farmerRole = Role::query()->where('code', RoleCode::Farmer->value)->firstOrFail();
        $traderRole = Role::query()->where('code', RoleCode::Trader->value)->firstOrFail();

        $farmer = new User([
            'full_name' => 'Hộ Expire',
            'email' => 'exp-farmer@example.test',
            'phone' => '0905666111',
            'password' => 'Password123!',
        ]);
        $farmer->role_id = $farmerRole->id;
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $trader = new User([
            'full_name' => 'Thương lái Expire',
            'email' => 'exp-trader@example.test',
            'phone' => '0905666222',
            'password' => 'Password123!',
        ]);
        $trader->role_id = $traderRole->id;
        $trader->status = UserStatus::Active;
        $trader->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Expire',
            'representative_name' => 'Nguyễn Văn Hạn',
            'phone' => '0905666333',
            'address' => 'Xuân Thành, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->save();

        $listing = $this->createListing($farm, $area, $species, $sizeGrade, 'Tôm hùm Expire 1');

        return compact('area', 'species', 'sizeGrade', 'farmer', 'trader', 'farm', 'listing');
    }

    private function createListing(
        Farm $farm,
        Area $area,
        LobsterSpecies $species,
        SizeGrade $sizeGrade,
        string $title,
    ): SupplyListing {
        $listing = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => $title,
            'reference_price' => 1400000,
            'expected_quantity_kg' => '80.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now()->subDay();
        $listing->save();

        return $listing;
    }
}
