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
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class RfqPartnerContactApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    public function test_guest_wrong_roles_inactive_users_and_outsiders_are_blocked(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertAcceptedRfqWithQuotation($ctx);

        $customer = $this->createUser(RoleCode::Customer, 'cnt-cust@example.test');
        $admin = $this->createUser(RoleCode::Admin, 'cnt-admin@example.test');
        $lockedTrader = $this->createUser(RoleCode::Trader, 'cnt-locked-tr@example.test', UserStatus::Locked);
        $pendingFarmer = $this->createUser(RoleCode::Farmer, 'cnt-pending-fm@example.test', UserStatus::Pending);
        $farmerNoFarm = $this->createUser(RoleCode::Farmer, 'cnt-nofarm@example.test');

        // 401 guest không Accept
        $this->get("/api/v1/rfqs/{$rfqId}/contact")
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json');

        // 403 CUSTOMER / ADMIN / inactive không Accept
        foreach ([$customer, $admin, $lockedTrader, $pendingFarmer] as $user) {
            Auth::forgetGuards();
            $this->withToken($this->issueToken($user))
                ->get("/api/v1/rfqs/{$rfqId}/contact")
                ->assertForbidden()
                ->assertHeader('Content-Type', 'application/json');
        }

        // 404 người ngoài cuộc & farmer chưa có hộ (Q-S4-7, Q-S4-8)
        foreach ([$ctx['trader2'], $ctx['farmer2'], $farmerNoFarm] as $outsider) {
            Auth::forgetGuards();
            $this->withToken($this->issueToken($outsider))
                ->get("/api/v1/rfqs/{$rfqId}/contact")
                ->assertNotFound()
                ->assertHeader('Content-Type', 'application/json')
                ->assertExactJson(['message' => __('validation.not_found')]);
        }

        // 404 ID sai định dạng / không tồn tại không Accept
        Auth::forgetGuards();
        $traderTok = $this->issueToken($ctx['trader1']);
        foreach (['abc', '0', '-1', '999999'] as $badId) {
            $this->withToken($traderTok)
                ->get("/api/v1/rfqs/{$badId}/contact")
                ->assertNotFound()
                ->assertHeader('Content-Type', 'application/json')
                ->assertExactJson(['message' => __('validation.not_found')]);
        }

        $this->assertSame(0, DB::table('audit_logs')->where('action', 'rfq.contact.view')->count());
    }

    /**
     * @return array<string, array{0: RfqStatus}>
     */
    public static function nonAcceptedStatusesProvider(): array
    {
        return [
            'new' => [RfqStatus::New],
            'sent' => [RfqStatus::Sent],
            'responding' => [RfqStatus::Responding],
            'quoted' => [RfqStatus::Quoted],
            'rejected' => [RfqStatus::Rejected],
            'expired' => [RfqStatus::Expired],
            'cancelled' => [RfqStatus::Cancelled],
        ];
    }

    #[DataProvider('nonAcceptedStatusesProvider')]
    public function test_contact_is_blocked_with_409_and_no_audit_for_every_non_accepted_status(RfqStatus $status): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261220-NC'.strtoupper(substr($status->value, 0, 4)), $ctx['listing'], $ctx['trader1'], $status);

        $traderRes = $this->withToken($this->issueToken($ctx['trader1']))
            ->getJson("/api/v1/rfqs/{$rfqId}/contact")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.contact_requires_accepted'));

        $this->assertStringNotContainsString($ctx['farm1']->phone, (string) $traderRes->getContent());
        $this->assertStringNotContainsString($ctx['farmer1']->phone, (string) $traderRes->getContent());

        Auth::forgetGuards();
        $farmerRes = $this->withToken($this->issueToken($ctx['farmer1']))
            ->getJson("/api/v1/rfqs/{$rfqId}/contact")
            ->assertConflict()
            ->assertJsonPath('message', __('rfq.contact_requires_accepted'));

        $this->assertStringNotContainsString($ctx['trader1']->phone, (string) $farmerRes->getContent());

        // RfqDetailResource báo can_view_contact = false
        $this->withToken($this->issueToken($ctx['farmer1']))
            ->getJson("/api/v1/rfqs/{$rfqId}")
            ->assertOk()
            ->assertJsonPath('data.can_view_contact', false);

        $this->assertSame(0, DB::table('audit_logs')->where('action', 'rfq.contact.view')->count());
    }

    public function test_both_parties_can_view_only_name_and_phone_after_accepted_with_audit_per_view_and_no_sensitive_leak(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertAcceptedRfqWithQuotation($ctx);

        $traderTok = $this->issueToken($ctx['trader1']);
        $farmerTok = $this->issueToken($ctx['farmer1']);

        Model::preventLazyLoading(true);

        // 1. TRADER xem liên hệ hộ nuôi (lần 1)
        $resTrader1 = $this->withToken($traderTok)->getJson("/api/v1/rfqs/{$rfqId}/contact");
        $resTrader1->assertOk()
            ->assertExactJson([
                'data' => [
                    'rfq_id' => $rfqId,
                    'rfq_code' => 'RFQ-20261220-ACC01',
                    'viewer_side' => 'buyer',
                    'partner_side' => 'seller',
                    'full_name' => 'Nguyễn Văn Đại Diện',
                    'farm_name' => 'Hộ nuôi Xuân Đài 1',
                    'phone' => '0905711111',
                ],
            ]);

        $rawTrader = (string) $resTrader1->getContent();
        $this->assertStringNotContainsString($ctx['farmer1']->email, $rawTrader);
        $this->assertStringNotContainsString('Số 10 Xuân Đài, Sông Cầu', $rawTrader);
        $this->assertStringNotContainsString('13.4512345', $rawTrader);
        $this->assertStringNotContainsString('109.2234567', $rawTrader);

        // 2. TRADER xem lại (lần 2) -> phải ghi bản ghi audit thứ 2
        $this->withToken($traderTok)->getJson("/api/v1/rfqs/{$rfqId}/contact")->assertOk();

        // 3. FARMER xem liên hệ thương lái
        Auth::forgetGuards();
        $resFarmer = $this->withToken($farmerTok)->getJson("/api/v1/rfqs/{$rfqId}/contact");
        $resFarmer->assertOk()
            ->assertExactJson([
                'data' => [
                    'rfq_id' => $rfqId,
                    'rfq_code' => 'RFQ-20261220-ACC01',
                    'viewer_side' => 'seller',
                    'partner_side' => 'buyer',
                    'full_name' => $ctx['trader1']->full_name,
                    'business_name' => 'Vựa hải sản Biển Đông',
                    'phone' => $ctx['trader1']->phone,
                ],
            ]);

        $rawFarmer = (string) $resFarmer->getContent();
        $this->assertStringNotContainsString($ctx['trader1']->email, $rawFarmer);
        $this->assertStringNotContainsString('Quy Nhơn, Bình Định', $rawFarmer);

        // 4. Audit ghi đúng 3 bản ghi (2 của trader, 1 của farmer) và KHÔNG lưu SĐT trong bất kỳ cột nào
        $audits = DB::table('audit_logs')
            ->where('action', 'rfq.contact.view')
            ->where('entity_type', 'rfq')
            ->where('entity_id', $rfqId)
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $audits);
        $this->assertSame($ctx['trader1']->id, (int) $audits[0]->actor_user_id);
        $this->assertSame($ctx['trader1']->id, (int) $audits[1]->actor_user_id);
        $this->assertSame($ctx['farmer1']->id, (int) $audits[2]->actor_user_id);

        foreach ($audits as $audit) {
            $joined = ($audit->old_values ?? '').' '.($audit->new_values ?? '');
            $this->assertStringNotContainsString('0905711111', $joined);
            $this->assertStringNotContainsString($ctx['trader1']->phone, $joined);
            $this->assertStringNotContainsString($ctx['farmer1']->phone, $joined);
            $newVals = json_decode((string) $audit->new_values, true);
            $this->assertContains($newVals['viewer_side'] ?? null, ['buyer', 'seller']);
            $this->assertContains($newVals['target_side'] ?? null, ['buyer', 'seller']);
        }

        // 5. RfqDetailResource bật can_view_contact = true nhưng KHÔNG nhúng SĐT
        $detail = $this->withToken($farmerTok)->getJson("/api/v1/rfqs/{$rfqId}")->assertOk();
        $detail->assertJsonPath('data.can_view_contact', true);
        $this->assertStringNotContainsString($ctx['trader1']->phone, (string) $detail->getContent());
    }

    public function test_contact_does_not_leak_phone_when_audit_recording_fails_and_works_with_soft_deleted_entities(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertAcceptedRfqWithQuotation($ctx);
        $traderTok = $this->issueToken($ctx['trader1']);

        // Khi audit lỗi -> 500 và tuyệt đối không trả SĐT trong body lỗi
        AuditLog::creating(static function (): never {
            throw new RuntimeException('Audit write failed');
        });
        try {
            $failRes = $this->withToken($traderTok)->getJson("/api/v1/rfqs/{$rfqId}/contact")->assertStatus(500);
            $this->assertStringNotContainsString('0905711111', (string) $failRes->getContent());
        } finally {
            AuditLog::flushEventListeners();
            AuditLog::boot();
        }

        // Vẫn xem được khi hộ nuôi bị xóa mềm sau thỏa thuận
        $ctx['farm1']->delete();
        Model::preventLazyLoading(true);
        $this->withToken($traderTok)->getJson("/api/v1/rfqs/{$rfqId}/contact")
            ->assertOk()
            ->assertJsonPath('data.phone', '0905711111');
    }

    public function test_contact_endpoint_enforces_read_rate_limit_returning_429_json(): void
    {
        config(['rfq.read_rate_limit_max_attempts' => 2]);

        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertAcceptedRfqWithQuotation($ctx);
        $traderTok = $this->issueToken($ctx['trader1']);

        $this->withToken($traderTok)->getJson("/api/v1/rfqs/{$rfqId}/contact")->assertOk();
        $this->withToken($traderTok)->getJson("/api/v1/rfqs/{$rfqId}/contact")->assertOk();
        $this->withToken($traderTok)->get("/api/v1/rfqs/{$rfqId}/contact")
            ->assertTooManyRequests()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    /**
     * @param  array{listing: SupplyListing, trader1: User, farmer1: User}  $ctx
     */
    private function insertAcceptedRfqWithQuotation(array $ctx): int
    {
        $rfqId = $this->insertRfq('RFQ-20261220-ACC01', $ctx['listing'], $ctx['trader1'], RfqStatus::Accepted);
        DB::table('quotations')->insert([
            'rfq_id' => $rfqId,
            'version_no' => 1,
            'proposed_by' => $ctx['farmer1']->id,
            'proposer_side' => QuotationSide::Seller->value,
            'unit_price' => 1450000,
            'quantity_kg' => '30.000',
            'valid_until' => now()->addDays(2),
            'status' => QuotationStatus::Accepted->value,
            'responded_by' => $ctx['trader1']->id,
            'responded_at' => now(),
            'created_at' => now()->subHour(),
        ]);

        return $rfqId;
    }

    private function insertRfq(string $code, SupplyListing $listing, User $buyer, RfqStatus $status): int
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
            'expires_at' => $now->copy()->addDays(7),
            'created_at' => $now,
            'updated_at' => $now,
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

        $farmer1 = $this->createUser(RoleCode::Farmer, 'cnt-farmer1@example.test');
        $farmer2 = $this->createUser(RoleCode::Farmer, 'cnt-farmer2@example.test');
        $trader1 = $this->createUser(RoleCode::Trader, 'cnt-trader1@example.test');
        $trader2 = $this->createUser(RoleCode::Trader, 'cnt-trader2@example.test');

        TraderProfile::query()->create([
            'user_id' => $trader1->id,
            'business_name' => 'Vựa hải sản Biển Đông',
            'address' => 'Quy Nhơn, Bình Định',
            'note' => 'Thu mua tôm hùm',
        ]);

        $farm1 = new Farm([
            'name' => 'Hộ nuôi Xuân Đài 1',
            'representative_name' => 'Nguyễn Văn Đại Diện',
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
            'name' => 'Bè bí mật',
            'area_id' => $area->id,
            'latitude' => 13.4512345,
            'longitude' => 109.2234567,
        ]);
        $raft->farm_id = $farm1->id;
        $raft->status = RaftStatus::Active;
        $raft->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft->save();

        $listing = new SupplyListing([
            'raft_id' => $raft->id,
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm bông loại 1',
            'reference_price' => 1420000,
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing->farm_id = $farm1->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now()->subDay();
        $listing->save();

        return compact('area', 'species', 'sizeGrade', 'farmer1', 'farmer2', 'trader1', 'trader2', 'farm1', 'farm2', 'listing');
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
        return $user->createToken('test-cnt-token')->plainTextToken;
    }
}
