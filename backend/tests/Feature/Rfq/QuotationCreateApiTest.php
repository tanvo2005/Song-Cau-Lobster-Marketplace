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

final class QuotationCreateApiTest extends TestCase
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

    public function test_seller_farmer_can_submit_initial_quotation_transitions_rfq_honors_q_s4_11_writes_sanitized_audit_and_exposes_deadline_at(): void
    {
        // Đặt thời điểm RFQ sắp hết hạn sau 1 ngày (ngày thứ 6 của RFQ 7 ngày) để kiểm tra Q-S4-11 Phương án A:
        // valid_until = now + 3 ngày (KHÔNG bị cắt ngắn theo rfq.expires_at, và rfq.expires_at không bị sửa).
        $now = Carbon::create(2026, 12, 19, 10, 0, 0, (string) config('app.timezone'));
        Carbon::setTestNow($now);

        $ctx = $this->createMarketplaceFixture();
        $originalExpiresAt = $now->copy()->addDay();
        $rfqId = $this->insertRfq(
            code: 'RFQ-20261219-INIT01',
            listing: $ctx['listing'],
            buyer: $ctx['trader'],
            status: RfqStatus::Sent,
            expiresAt: $originalExpiresAt,
        );

        $farmerToken = $this->issueToken($ctx['farmer1']);
        $deliveryDate = $now->copy()->addDays(2)->format('Y-m-d');

        Model::preventLazyLoading(true);

        $response = $this->withToken($farmerToken)->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1390000,
            'quantity_kg' => '80.000', // biên bằng available_quantity_kg (80.000) -> hợp lệ
            'delivery_terms' => '  Giao sáng sớm tại bến Xuân Đài  ',
            'payment_terms' => '  Chuyển khoản ngoại tuyến sau khi cân thực tế  ',
            'delivery_date' => $deliveryDate,
            'note' => '  Tôm khỏe, đóng thùng oxy  ',
            // Các trường server kiểm soát phải bị bỏ qua
            'rfq_id' => 999999,
            'version_no' => 9,
            'proposed_by' => $ctx['trader']->id,
            'proposer_side' => 'buyer',
            'status' => 'accepted',
            'valid_until' => '2030-01-01T00:00:00Z',
            'responded_by' => $ctx['trader']->id,
            'responded_at' => '2026-12-19T11:00:00Z',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'rfq_id',
                    'version_no',
                    'proposer_side',
                    'unit_price',
                    'quantity_kg',
                    'delivery_terms',
                    'payment_terms',
                    'delivery_date',
                    'note',
                    'valid_until',
                    'status',
                    'proposed_by' => ['id', 'full_name'],
                    'responded_at',
                    'created_at',
                ],
                'message',
            ])
            ->assertJsonPath('data.rfq_id', $rfqId)
            ->assertJsonPath('data.version_no', 1)
            ->assertJsonPath('data.proposer_side', 'seller')
            ->assertJsonPath('data.unit_price', 1390000)
            ->assertJsonPath('data.quantity_kg', '80.000')
            ->assertJsonPath('data.delivery_terms', 'Giao sáng sớm tại bến Xuân Đài')
            ->assertJsonPath('data.payment_terms', 'Chuyển khoản ngoại tuyến sau khi cân thực tế')
            ->assertJsonPath('data.delivery_date', $deliveryDate)
            ->assertJsonPath('data.note', 'Tôm khỏe, đóng thùng oxy')
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.proposed_by.id', $ctx['farmer1']->id)
            ->assertJsonPath('data.responded_at', null);

        $quotationId = (int) $response->json('data.id');
        $validUntil = Carbon::parse((string) $response->json('data.valid_until'));
        $this->assertTrue($validUntil->equalTo($now->copy()->addDays(3)));
        $this->assertTrue($validUntil->greaterThan($originalExpiresAt));

        // RFQ chuyển sang quoted và giữ nguyên expires_at gốc
        $rfqRow = DB::table('rfqs')->where('id', $rfqId)->first();
        $this->assertNotNull($rfqRow);
        $this->assertSame('quoted', $rfqRow->status);
        $this->assertTrue(Carbon::parse((string) $rfqRow->expires_at)->equalTo($originalExpiresAt));

        // Ghi audit_logs với action quotation.create, KHÔNG chứa văn bản tự do
        $audit = DB::table('audit_logs')
            ->where('action', 'quotation.create')
            ->where('entity_type', 'quotation')
            ->where('entity_id', $quotationId)
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($ctx['farmer1']->id, (int) $audit->actor_user_id);
        $auditNewValues = json_decode((string) $audit->new_values, true);
        $this->assertSame($rfqId, $auditNewValues['rfq_id'] ?? null);
        $this->assertSame(1, $auditNewValues['version_no'] ?? null);
        $this->assertSame(1390000, $auditNewValues['unit_price'] ?? null);
        $this->assertSame('80.000', $auditNewValues['quantity_kg'] ?? null);
        $this->assertArrayNotHasKey('note', $auditNewValues);
        $this->assertArrayNotHasKey('delivery_terms', $auditNewValues);
        $this->assertArrayNotHasKey('payment_terms', $auditNewValues);

        // Không lộ thông tin liên hệ hay cột nội bộ trong response 201
        $raw201 = (string) $response->getContent();
        $this->assertStringNotContainsString($ctx['farmer1']->phone, $raw201);
        $this->assertStringNotContainsString($ctx['trader']->phone, $raw201);
        $this->assertStringNotContainsString($ctx['farmer1']->email ?? '', $raw201);
        $this->assertStringNotContainsString('13.4512345', $raw201);
        $this->assertStringNotContainsString('accepted_rfq_id', $raw201);

        // Kiểm tra GET /api/v1/rfqs (latest_quotation + deadline_at) và GET /api/v1/rfqs/{rfq} (quotations[] + deadline_at)
        $listRes = $this->withToken($farmerToken)->getJson('/api/v1/rfqs');
        $listRes->assertOk()
            ->assertJsonPath('data.0.id', $rfqId)
            ->assertJsonPath('data.0.status', 'quoted')
            ->assertJsonPath('data.0.turn', 'buyer')
            ->assertJsonPath('data.0.deadline_at', $validUntil->toISOString())
            ->assertJsonPath('data.0.latest_quotation.id', $quotationId)
            ->assertJsonPath('data.0.latest_quotation.version_no', 1)
            ->assertJsonPath('data.0.latest_quotation.unit_price', 1390000);

        $detailRes = $this->withToken($farmerToken)->getJson("/api/v1/rfqs/{$rfqId}");
        $detailRes->assertOk()
            ->assertJsonPath('data.id', $rfqId)
            ->assertJsonPath('data.deadline_at', $validUntil->toISOString())
            ->assertJsonCount(1, 'data.quotations')
            ->assertJsonPath('data.quotations.0.id', $quotationId)
            ->assertJsonPath('data.quotations.0.unit_price', 1390000);
    }

    public function test_quotation_validity_days_is_configurable_and_blank_optional_fields_normalize_to_null(): void
    {
        $now = Carbon::create(2026, 12, 19, 9, 0, 0, (string) config('app.timezone'));
        Carbon::setTestNow($now);
        config(['rfq.quotation_validity_days' => 5]);

        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-CFG001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $token = $this->issueToken($ctx['farmer1']);

        $response = $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => 25,
            'delivery_terms' => '   ',
            'payment_terms' => '   ',
            'delivery_date' => '   ',
            'note' => '   ',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.quantity_kg', '25.000')
            ->assertJsonPath('data.delivery_terms', null)
            ->assertJsonPath('data.payment_terms', null)
            ->assertJsonPath('data.delivery_date', null)
            ->assertJsonPath('data.note', null);

        $this->assertTrue(Carbon::parse((string) $response->json('data.valid_until'))->equalTo($now->copy()->addDays(5)));
    }

    public function test_deadline_at_computes_correctly_for_sent_quoted_responding_and_terminal_rfqs_without_n_plus_one(): void
    {
        $now = Carbon::create(2026, 12, 19, 12, 0, 0, (string) config('app.timezone'));
        Carbon::setTestNow($now);

        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);

        $sentExp = $now->copy()->addDays(7);
        $sentId = $this->insertRfq('RFQ-20261219-DL0001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent, $sentExp);

        $listing2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin DL2');
        $respId = $this->insertRfq('RFQ-20261219-DL0002', $listing2, $ctx['trader'], RfqStatus::Responding, $now->copy()->addDay());
        // V1 đã countered, V2 đang sent -> deadline_at phải là valid_until của V2
        $v1ValidUntil = $now->copy()->addDays(2);
        $v2ValidUntil = $now->copy()->addDays(4);
        DB::table('quotations')->insert([
            [
                'rfq_id' => $respId,
                'version_no' => 1,
                'proposed_by' => $ctx['farmer1']->id,
                'proposer_side' => QuotationSide::Seller->value,
                'unit_price' => 1450000,
                'quantity_kg' => '20.000',
                'valid_until' => $v1ValidUntil,
                'status' => QuotationStatus::Countered->value,
                'created_at' => $now,
            ],
            [
                'rfq_id' => $respId,
                'version_no' => 2,
                'proposed_by' => $ctx['trader']->id,
                'proposer_side' => QuotationSide::Buyer->value,
                'unit_price' => 1380000,
                'quantity_kg' => '20.000',
                'valid_until' => $v2ValidUntil,
                'status' => QuotationStatus::Sent->value,
                'created_at' => $now->copy()->addMinute(),
            ],
        ]);

        $listing3 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin DL3');
        $accId = $this->insertRfq('RFQ-20261219-DL0003', $listing3, $ctx['trader'], RfqStatus::Accepted, $now->copy()->addDays(5));

        Model::preventLazyLoading(true);

        $list = $this->withToken($token)->getJson('/api/v1/rfqs')->assertOk();
        $byId = [];
        foreach ($list->json('data') as $row) {
            $byId[$row['id']] = $row;
        }

        $this->assertSame($sentExp->toISOString(), $byId[$sentId]['deadline_at']);
        $this->assertNull($byId[$sentId]['latest_quotation']);
        $this->assertSame($v2ValidUntil->toISOString(), $byId[$respId]['deadline_at']);
        $this->assertSame(2, $byId[$respId]['latest_quotation']['version_no']);
        $this->assertNull($byId[$accId]['deadline_at']);

        // Kiểm tra trên endpoint chi tiết cho cả 3 trường hợp
        $this->withToken($token)->getJson("/api/v1/rfqs/{$sentId}")
            ->assertOk()
            ->assertJsonPath('data.deadline_at', $sentExp->toISOString())
            ->assertJsonCount(0, 'data.quotations');

        $this->withToken($token)->getJson("/api/v1/rfqs/{$respId}")
            ->assertOk()
            ->assertJsonPath('data.deadline_at', $v2ValidUntil->toISOString())
            ->assertJsonCount(2, 'data.quotations')
            ->assertJsonPath('data.quotations.0.version_no', 1)
            ->assertJsonPath('data.quotations.1.version_no', 2);

        $this->withToken($token)->getJson("/api/v1/rfqs/{$accId}")
            ->assertOk()
            ->assertJsonPath('data.deadline_at', null);
    }

    public function test_unauthenticated_guest_receives_401_json_without_accept_header(): void
    {
        $this->post('/api/v1/rfqs/1/quotations', [
            'unit_price' => 1400000,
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
            'trader' => [RoleCode::Trader],
            'customer' => [RoleCode::Customer],
            'admin' => [RoleCode::Admin],
        ];
    }

    #[DataProvider('forbiddenRolesProvider')]
    public function test_non_farmer_roles_receive_403_json_even_without_accept_header(RoleCode $roleCode): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-R40301', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);

        $user = $roleCode === RoleCode::Trader
            ? $ctx['trader']
            : $this->createUser($roleCode, 'quote-forb-'.$roleCode->value.'@example.test');
        $token = $this->issueToken($user);

        $this->withToken($token)->post("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '10.000',
        ])
            ->assertForbidden()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    /**
     * @return array<string, array{0: UserStatus}>
     */
    public static function inactiveStatusesProvider(): array
    {
        return [
            'locked' => [UserStatus::Locked],
            'pending' => [UserStatus::Pending],
        ];
    }

    #[DataProvider('inactiveStatusesProvider')]
    public function test_inactive_farmer_receives_403_json(UserStatus $status): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-INAC01', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $farmer = $this->createUser(RoleCode::Farmer, 'quote-inact-'.$status->value.'@example.test', $status);
        $token = $this->issueToken($farmer);

        $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '10.000',
        ])
            ->assertForbidden()
            ->assertJsonStructure(['message']);
    }

    public function test_other_farmer_farmer_without_farm_and_invalid_ids_receive_uniform_404_json_without_accept_header(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-IDOR01', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);

        $payload = [
            'unit_price' => 1400000,
            'quantity_kg' => '10.000',
        ];

        // Hộ nuôi khác -> 404
        $otherFarmerToken = $this->issueToken($ctx['farmer2']);
        $this->withToken($otherFarmerToken)->post("/api/v1/rfqs/{$rfqId}/quotations", $payload)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);

        // Hộ nuôi chưa tạo hồ sơ hộ -> 404
        Auth::forgetGuards();
        $noFarmFarmer = $this->createUser(RoleCode::Farmer, 'quote-nofarm@example.test');
        $this->withToken($this->issueToken($noFarmFarmer))->post("/api/v1/rfqs/{$rfqId}/quotations", $payload)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);

        // Chủ hộ gọi với ID sai định dạng hoặc không tồn tại -> 404
        Auth::forgetGuards();
        $ownerToken = $this->issueToken($ctx['farmer1']);
        foreach (['9999999', 'abc', '0', '-1', '1.5'] as $badId) {
            $this->withToken($ownerToken)->post("/api/v1/rfqs/{$badId}/quotations", $payload)
                ->assertNotFound()
                ->assertHeader('Content-Type', 'application/json')
                ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);
        }
    }

    /**
     * @return array<string, array{0: RfqStatus}>
     */
    public static function nonSentRfqStatusesProvider(): array
    {
        return [
            'new' => [RfqStatus::New],
            'quoted' => [RfqStatus::Quoted],
            'responding' => [RfqStatus::Responding],
            'accepted' => [RfqStatus::Accepted],
            'rejected' => [RfqStatus::Rejected],
            'expired' => [RfqStatus::Expired],
            'cancelled' => [RfqStatus::Cancelled],
        ];
    }

    #[DataProvider('nonSentRfqStatusesProvider')]
    public function test_submitting_initial_quotation_returns_409_when_rfq_is_not_sent(RfqStatus $status): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-NST001', $ctx['listing'], $ctx['trader'], $status);
        $token = $this->issueToken($ctx['farmer1']);

        $this->withToken($token)->post("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '20.000',
        ])
            ->assertConflict()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);

        $this->assertSame(0, DB::table('quotations')->count());
    }

    public function test_second_submit_on_same_rfq_returns_409_and_does_not_write_second_quotation_or_audit(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-DUPV1', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $token = $this->issueToken($ctx['farmer1']);

        $payload = [
            'unit_price' => 1400000,
            'quantity_kg' => '20.000',
        ];

        $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/quotations", $payload)->assertCreated();
        $this->withToken($token)->post("/api/v1/rfqs/{$rfqId}/quotations", $payload)
            ->assertConflict()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);

        $this->assertSame(1, DB::table('quotations')->where('rfq_id', $rfqId)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'quotation.create')->count());
    }

    public function test_expired_rfq_at_exact_boundary_or_past_returns_409(): void
    {
        $now = Carbon::create(2026, 12, 19, 14, 0, 0, (string) config('app.timezone'));
        Carbon::setTestNow($now);

        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['farmer1']);

        // Biên bằng: expires_at === now -> coi như đã hết hạn -> 409
        $boundaryId = $this->insertRfq('RFQ-20261219-EXP001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent, $now);
        $this->withToken($token)->postJson("/api/v1/rfqs/{$boundaryId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '15.000',
        ])->assertConflict();

        // Quá hạn trước 1 giây -> 409
        $listing2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin hết hạn');
        $pastId = $this->insertRfq('RFQ-20261219-EXP002', $listing2, $ctx['trader'], RfqStatus::Sent, $now->copy()->subSecond());
        $this->withToken($token)->postJson("/api/v1/rfqs/{$pastId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '15.000',
        ])->assertConflict();
    }

    /**
     * @return array<string, array{0: SupplyListingStatus}>
     */
    public static function nonOpenListingStatusesProvider(): array
    {
        return [
            'draft' => [SupplyListingStatus::Draft],
            'pending_review' => [SupplyListingStatus::PendingReview],
            'sold_out' => [SupplyListingStatus::SoldOut],
            'closed' => [SupplyListingStatus::Closed],
            'rejected' => [SupplyListingStatus::Rejected],
            'hidden' => [SupplyListingStatus::Hidden],
        ];
    }

    #[DataProvider('nonOpenListingStatusesProvider')]
    public function test_initial_quotation_returns_409_when_listing_is_not_open(SupplyListingStatus $listingStatus): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-LST001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);

        $ctx['listing']->status = $listingStatus;
        $ctx['listing']->save();

        $token = $this->issueToken($ctx['farmer1']);

        $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '15.000',
        ])->assertConflict()
            ->assertJsonStructure(['message']);
    }

    public function test_initial_quotation_returns_409_when_listing_or_farm_is_soft_deleted(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-SDEL01', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $token = $this->issueToken($ctx['farmer1']);

        // Tin đăng xóa mềm -> 409
        $ctx['listing']->delete();
        $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '15.000',
        ])->assertConflict();

        // Khôi phục tin, xóa mềm hộ nuôi -> 409
        $ctx['listing']->restore();
        $ctx['farm1']->delete();
        $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '15.000',
        ])->assertConflict();
    }

    public function test_quantity_exceeding_listing_available_quantity_returns_422_mentioning_remaining_stock(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-STK001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $token = $this->issueToken($ctx['farmer1']);

        // Listing có available_quantity_kg = 80.000; gửi 80.001 phải trả 422 và nêu rõ 80.000
        $response = $this->withToken($token)->post("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '80.001',
        ]);

        $response->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors(['quantity_kg']);

        $qtyErrors = $response->json('errors.quantity_kg');
        $this->assertIsArray($qtyErrors);
        $this->assertStringContainsString('80.000', (string) ($qtyErrors[0] ?? ''));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPayloadProvider(): array
    {
        return [
            'missing unit_price' => [['quantity_kg' => '10.000'], 'unit_price'],
            'zero unit_price' => [['unit_price' => 0, 'quantity_kg' => '10.000'], 'unit_price'],
            'negative unit_price' => [['unit_price' => -500, 'quantity_kg' => '10.000'], 'unit_price'],
            'decimal unit_price' => [['unit_price' => 1400000.5, 'quantity_kg' => '10.000'], 'unit_price'],
            'missing quantity_kg' => [['unit_price' => 1400000], 'quantity_kg'],
            'zero quantity_kg' => [['unit_price' => 1400000, 'quantity_kg' => '0.000'], 'quantity_kg'],
            'negative quantity_kg' => [['unit_price' => 1400000, 'quantity_kg' => '-5.000'], 'quantity_kg'],
            'too many decimals' => [['unit_price' => 1400000, 'quantity_kg' => '10.1234'], 'quantity_kg'],
            'past delivery_date' => [['unit_price' => 1400000, 'quantity_kg' => '10.000', 'delivery_date' => '2026-12-18'], 'delivery_date'],
            'bad delivery_date format' => [['unit_price' => 1400000, 'quantity_kg' => '10.000', 'delivery_date' => '19/12/2026'], 'delivery_date'],
            'delivery_terms over 500' => [['unit_price' => 1400000, 'quantity_kg' => '10.000', 'delivery_terms' => str_repeat('a', 501)], 'delivery_terms'],
            'payment_terms over 500' => [['unit_price' => 1400000, 'quantity_kg' => '10.000', 'payment_terms' => str_repeat('b', 501)], 'payment_terms'],
            'note over 1000' => [['unit_price' => 1400000, 'quantity_kg' => '10.000', 'note' => str_repeat('c', 1001)], 'note'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloadProvider')]
    public function test_invalid_payloads_return_422_json_without_accept_header(array $payload, string $expectedErrorKey): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 19, 10, 0, 0, (string) config('app.timezone')));

        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-VAL001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $token = $this->issueToken($ctx['farmer1']);

        $this->withToken($token)->post("/api/v1/rfqs/{$rfqId}/quotations", $payload)
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors([$expectedErrorKey]);
    }

    public function test_database_uq_quote_version_violation_maps_to_409_not_500(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-RAC001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $token = $this->issueToken($ctx['farmer1']);

        $injected = false;
        Quotation::creating(static function (Quotation $quotation) use (&$injected): void {
            if (! $injected) {
                $injected = true;
                DB::table('quotations')->insert([
                    'rfq_id' => $quotation->rfq_id,
                    'version_no' => 1,
                    'proposed_by' => $quotation->proposed_by,
                    'proposer_side' => QuotationSide::Seller->value,
                    'unit_price' => 1450000,
                    'quantity_kg' => '15.000',
                    'valid_until' => now()->addDays(3),
                    'status' => QuotationStatus::Sent->value,
                    'created_at' => now(),
                ]);
            }
        });

        $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '15.000',
        ])
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertSame(0, DB::table('audit_logs')->where('action', 'quotation.create')->count());
    }

    public function test_initial_quotation_rolls_back_atomically_when_audit_log_fails(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-RBK001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $token = $this->issueToken($ctx['farmer1']);

        AuditLog::creating(static function (): void {
            throw new RuntimeException('Simulated audit failure');
        });

        $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
            'unit_price' => 1400000,
            'quantity_kg' => '20.000',
        ])->assertStatus(500);

        $this->assertSame(0, DB::table('quotations')->where('rfq_id', $rfqId)->count());
        $this->assertSame('sent', DB::table('rfqs')->where('id', $rfqId)->value('status'));
    }

    public function test_rfq_negotiate_rate_limit_returns_429_json_without_accept_header(): void
    {
        config(['rfq.negotiate_rate_limit_max_attempts' => 2]);

        $ctx = $this->createMarketplaceFixture();
        $listing2 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin RL2');
        $listing3 = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin RL3');

        $rfq1 = $this->insertRfq('RFQ-20261219-RL0001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $rfq2 = $this->insertRfq('RFQ-20261219-RL0002', $listing2, $ctx['trader'], RfqStatus::Sent);
        $rfq3 = $this->insertRfq('RFQ-20261219-RL0003', $listing3, $ctx['trader'], RfqStatus::Sent);

        $token = $this->issueToken($ctx['farmer1']);
        $payload = ['unit_price' => 1400000, 'quantity_kg' => '10.000'];

        $this->withToken($token)->postJson("/api/v1/rfqs/{$rfq1}/quotations", $payload)->assertCreated();
        $this->withToken($token)->postJson("/api/v1/rfqs/{$rfq2}/quotations", $payload)->assertCreated();
        $this->withToken($token)->post("/api/v1/rfqs/{$rfq3}/quotations", $payload)
            ->assertTooManyRequests()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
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

    /**
     * @return array{
     *   area: Area,
     *   species: LobsterSpecies,
     *   sizeGrade: SizeGrade,
     *   farmer1: User,
     *   farmer2: User,
     *   trader: User,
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

        $farmer1 = $this->createUser(RoleCode::Farmer, 'quote-create-farmer1@example.test');
        $farmer2 = $this->createUser(RoleCode::Farmer, 'quote-create-farmer2@example.test');
        $trader = $this->createUser(RoleCode::Trader, 'quote-create-trader@example.test');

        TraderProfile::query()->create([
            'user_id' => $trader->id,
            'business_name' => 'Vựa hải sản Biển Đông',
            'address' => 'Quy Nhơn, Bình Định',
            'note' => 'Thu mua tôm hùm',
        ]);

        $farm1 = new Farm([
            'name' => 'Hộ nuôi Xuân Đài 1',
            'representative_name' => 'Nguyễn Văn Một',
            'phone' => '0905611111',
            'address' => 'Số 10 Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm1->owner_user_id = $farmer1->id;
        $farm1->verification_status = FarmVerificationStatus::Verified;
        $farm1->save();

        $farm2 = new Farm([
            'name' => 'Hộ nuôi Xuân Đài 2',
            'representative_name' => 'Nguyễn Văn Hai',
            'phone' => '0905622222',
            'address' => 'Số 20 Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm2->owner_user_id = $farmer2->id;
        $farm2->verification_status = FarmVerificationStatus::Verified;
        $farm2->save();

        $raft = new Raft([
            'code' => 'BE-Q01',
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
            'trader' => $trader,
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
        return $user->createToken('test-quote-token')->plainTextToken;
    }
}
