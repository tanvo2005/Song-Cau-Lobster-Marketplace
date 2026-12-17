<?php

declare(strict_types=1);

namespace Tests\Feature\Rfq;

use App\Enums\FarmVerificationStatus;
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
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RfqDetailApiTest extends TestCase
{
    use RefreshDatabase;

    private const RFQ_ENDPOINT = '/api/v1/rfqs';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    public function test_unauthenticated_guest_receives_401_json_even_without_accept_header(): void
    {
        $this->get(self::RFQ_ENDPOINT.'/1')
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
    public function test_customer_and_admin_receive_403_json_even_without_accept_header(RoleCode $roleCode): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261217-D40301', $ctx['listing1'], $ctx['trader1'], RfqStatus::Sent);
        $user = $this->createUser($roleCode, 'rfq-detail-forbidden-'.$roleCode->value.'@example.test');
        $token = $this->issueToken($user);

        $this->withToken($token)->get(self::RFQ_ENDPOINT.'/'.$rfqId)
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
        $user = $this->createUser($roleCode, 'rfq-detail-'.$roleCode->value.'-'.$status->value.'@example.test', $status);
        $token = $this->issueToken($user);

        $this->withToken($token)->getJson(self::RFQ_ENDPOINT.'/1')
            ->assertForbidden()
            ->assertJsonStructure(['message']);
    }

    public function test_owner_trader_can_view_rfq_detail_without_n_plus_one_or_private_data(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq(
            code: 'RFQ-20261217-DT0001',
            listing: $ctx['listing1'],
            buyer: $ctx['trader1'],
            status: RfqStatus::Accepted,
            qty: '55.750',
            targetPrice: 1390000,
            neededByDate: '2026-12-28',
            note: 'Cần hàng tươi đóng thùng oxy lúc 5h sáng',
        );

        $token = $this->issueToken($ctx['trader1']);

        Model::preventLazyLoading(true);

        $response = $this->withToken($token)->getJson(self::RFQ_ENDPOINT.'/'.$rfqId);

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'code',
                    'listing_id',
                    'buyer_id',
                    'seller_farm_id',
                    'species_id',
                    'size_grade_id',
                    'requested_quantity_kg',
                    'target_unit_price',
                    'needed_by_date',
                    'expires_at',
                    'note',
                    'status',
                    'sent_at',
                    'created_at',
                    'updated_at',
                    'viewer_side',
                    'turn',
                    'agreement',
                    'listing' => ['id', 'title', 'reference_price', 'available_quantity_kg', 'status', 'area' => ['id', 'code', 'name', 'level']],
                    'species' => ['id', 'code', 'name'],
                    'size_grade' => ['id', 'code', 'name', 'min_weight_g', 'max_weight_g'],
                    'counterparty' => ['type', 'id', 'name', 'verification_status', 'area' => ['id', 'code', 'name', 'level']],
                ],
            ])
            ->assertJsonPath('data.id', $rfqId)
            ->assertJsonPath('data.code', 'RFQ-20261217-DT0001')
            ->assertJsonPath('data.requested_quantity_kg', '55.750')
            ->assertJsonPath('data.target_unit_price', 1390000)
            ->assertJsonPath('data.needed_by_date', '2026-12-28')
            ->assertJsonPath('data.note', 'Cần hàng tươi đóng thùng oxy lúc 5h sáng')
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.viewer_side', 'buyer')
            ->assertJsonPath('data.turn', null)
            ->assertJsonPath('data.agreement', null)
            ->assertJsonPath('data.listing.id', $ctx['listing1']->id)
            ->assertJsonPath('data.listing.reference_price', 1420000)
            ->assertJsonPath('data.listing.available_quantity_kg', '80.000')
            ->assertJsonPath('data.counterparty.type', 'seller_farm')
            ->assertJsonPath('data.counterparty.id', $ctx['farm1']->id);

        // Không lộ thông tin liên hệ (kể cả khi status = accepted — BR23 chỉ mở ở S4-06b), tọa độ bè hay cột nội bộ
        $rawBody = (string) $response->getContent();
        $this->assertStringNotContainsString('13.4512345', $rawBody);
        $this->assertStringNotContainsString('109.2234567', $rawBody);
        $this->assertStringNotContainsString('latitude', $rawBody);
        $this->assertStringNotContainsString('longitude', $rawBody);
        $this->assertStringNotContainsString('active_buyer_listing_key', $rawBody);
        $this->assertStringNotContainsString($ctx['farm1']->phone, $rawBody);
        $this->assertStringNotContainsString($ctx['farm1']->address, $rawBody);
        $this->assertStringNotContainsString($ctx['farmer1']->email ?? '', $rawBody);
        $this->assertArrayNotHasKey('contact', $response->json('data'));
        $this->assertArrayNotHasKey('phone', $response->json('data.counterparty'));
        $this->assertArrayNotHasKey('address', $response->json('data.counterparty'));
        $this->assertArrayNotHasKey('email', $response->json('data.counterparty'));
        $this->assertArrayNotHasKey('owner_user_id', $response->json('data.counterparty'));
        $this->assertArrayNotHasKey('raft', $response->json('data'));
        $this->assertArrayNotHasKey('raft_id', $response->json('data'));
    }

    public function test_seller_farmer_can_view_rfq_detail_without_n_plus_one_or_buyer_contact_leak(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq(
            code: 'RFQ-20261217-DF0001',
            listing: $ctx['listing1'],
            buyer: $ctx['trader1'],
            status: RfqStatus::Accepted,
            qty: '30.500',
            targetPrice: 1410000,
            neededByDate: '2026-12-27',
            note: 'Yêu cầu tôm khỏe, không rụng râu',
        );

        $token = $this->issueToken($ctx['farmer1']);

        Model::preventLazyLoading(true);

        $response = $this->withToken($token)->getJson(self::RFQ_ENDPOINT.'/'.$rfqId);

        $response->assertOk()
            ->assertJsonPath('data.id', $rfqId)
            ->assertJsonPath('data.viewer_side', 'seller')
            ->assertJsonPath('data.turn', null)
            ->assertJsonPath('data.agreement', null)
            ->assertJsonPath('data.note', 'Yêu cầu tôm khỏe, không rụng râu')
            ->assertJsonPath('data.listing.reference_price', 1420000)
            ->assertJsonPath('data.listing.available_quantity_kg', '80.000')
            ->assertJsonPath('data.counterparty.type', 'buyer')
            ->assertJsonPath('data.counterparty.id', $ctx['trader1']->id)
            ->assertJsonPath('data.counterparty.full_name', $ctx['trader1']->full_name)
            ->assertJsonPath('data.counterparty.business_name', 'Vựa hải sản Sông Cầu 1');

        $rawBody = (string) $response->getContent();
        $this->assertStringNotContainsString($ctx['trader1']->phone, $rawBody);
        $this->assertStringNotContainsString($ctx['trader1']->email ?? '', $rawBody);
        $this->assertStringNotContainsString('Quy Nhơn, Bình Định', $rawBody);
        $this->assertStringNotContainsString('active_buyer_listing_key', $rawBody);
        $this->assertArrayNotHasKey('contact', $response->json('data'));
        $this->assertArrayNotHasKey('phone', $response->json('data.counterparty'));
        $this->assertArrayNotHasKey('email', $response->json('data.counterparty'));
        $this->assertArrayNotHasKey('address', $response->json('data.counterparty'));
    }

    public function test_non_participants_receive_uniform_404_json_without_leaking_existence(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261217-IDOR01', $ctx['listing1'], $ctx['trader1'], RfqStatus::Sent);

        // Thương lái khác -> 404 (kể cả không có header Accept)
        $otherTraderToken = $this->issueToken($ctx['trader2']);
        $this->withToken($otherTraderToken)->get(self::RFQ_ENDPOINT.'/'.$rfqId)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);

        // Hộ nuôi khác -> 404
        Auth::forgetGuards();
        $otherFarmerToken = $this->issueToken($ctx['farmer2']);
        $this->withToken($otherFarmerToken)->get(self::RFQ_ENDPOINT.'/'.$rfqId)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);

        // Hộ nuôi chưa tạo hồ sơ hộ -> 404
        Auth::forgetGuards();
        $farmerWithoutFarm = $this->createUser(RoleCode::Farmer, 'rfq-detail-nofarm@example.test');
        $noFarmToken = $this->issueToken($farmerWithoutFarm);
        $this->withToken($noFarmToken)->get(self::RFQ_ENDPOINT.'/'.$rfqId)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidOrMissingIdsProvider(): array
    {
        return [
            'non-existent id' => ['9999999'],
            'alphabetic' => ['abc'],
            'zero' => ['0'],
            'negative' => ['-1'],
            'decimal' => ['1.5'],
            'overflow integer' => ['999999999999999999999999'],
        ];
    }

    #[DataProvider('invalidOrMissingIdsProvider')]
    public function test_invalid_or_missing_rfq_id_returns_uniform_404_json_without_accept_header(string $rawId): void
    {
        $this->seed(CatalogSeeder::class);
        $trader = $this->createUser(RoleCode::Trader, 'rfq-detail-404@example.test');
        $token = $this->issueToken($trader);

        $this->withToken($token)->get(self::RFQ_ENDPOINT.'/'.$rawId)
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy dữ liệu yêu cầu.']);
    }

    /**
     * @return array<string, array{0: RfqStatus, 1: string|null}>
     */
    public static function statusTurnProvider(): array
    {
        return [
            'new' => [RfqStatus::New, null],
            'sent' => [RfqStatus::Sent, 'seller'],
            'responding' => [RfqStatus::Responding, 'seller'],
            'quoted' => [RfqStatus::Quoted, 'buyer'],
            'accepted' => [RfqStatus::Accepted, null],
            'rejected' => [RfqStatus::Rejected, null],
            'expired' => [RfqStatus::Expired, null],
            'cancelled' => [RfqStatus::Cancelled, null],
        ];
    }

    #[DataProvider('statusTurnProvider')]
    public function test_turn_matches_expected_side_for_each_rfq_status(RfqStatus $status, ?string $expectedTurn): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261217-TRN001', $ctx['listing1'], $ctx['trader1'], $status);
        $token = $this->issueToken($ctx['trader1']);

        $this->withToken($token)->getJson(self::RFQ_ENDPOINT.'/'.$rfqId)
            ->assertOk()
            ->assertJsonPath('data.status', $status->value)
            ->assertJsonPath('data.turn', $expectedTurn);
    }

    public function test_rfq_detail_remains_accessible_when_listing_farm_or_buyer_is_soft_deleted(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261217-DDEL01', $ctx['listing1'], $ctx['trader1'], RfqStatus::Quoted);

        $traderToken = $this->issueToken($ctx['trader1']);
        $farmerToken = $this->issueToken($ctx['farmer1']);

        $ctx['listing1']->delete();
        $ctx['farm1']->delete();

        Model::preventLazyLoading(true);

        $this->withToken($traderToken)->getJson(self::RFQ_ENDPOINT.'/'.$rfqId)
            ->assertOk()
            ->assertJsonPath('data.id', $rfqId)
            ->assertJsonPath('data.listing.id', $ctx['listing1']->id)
            ->assertJsonPath('data.counterparty.id', $ctx['farm1']->id);

        $ctx['trader1']->delete();
        Auth::forgetGuards();

        $this->withToken($farmerToken)->getJson(self::RFQ_ENDPOINT.'/'.$rfqId)
            ->assertOk()
            ->assertJsonPath('data.id', $rfqId)
            ->assertJsonPath('data.listing.id', $ctx['listing1']->id)
            ->assertJsonPath('data.counterparty.id', $ctx['trader1']->id)
            ->assertJsonPath('data.counterparty.full_name', $ctx['trader1']->full_name);
    }

    public function test_rfq_detail_rate_limit_returns_429_json(): void
    {
        config(['rfq.read_rate_limit_max_attempts' => 2]);

        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261217-DRL001', $ctx['listing1'], $ctx['trader1'], RfqStatus::Sent);
        $token = $this->issueToken($ctx['trader1']);

        $this->withToken($token)->getJson(self::RFQ_ENDPOINT.'/'.$rfqId)->assertOk();
        $this->withToken($token)->getJson(self::RFQ_ENDPOINT.'/'.$rfqId)->assertOk();
        $this->withToken($token)->get(self::RFQ_ENDPOINT.'/'.$rfqId)
            ->assertTooManyRequests()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    private function insertRfq(
        string $code,
        SupplyListing $listing,
        User $buyer,
        RfqStatus $status,
        string $qty = '25.000',
        ?int $targetPrice = 1400000,
        ?string $neededByDate = '2026-12-25',
        ?string $note = 'Ghi chú RFQ',
    ): int {
        $now = now();

        return DB::table('rfqs')->insertGetId([
            'code' => $code,
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_farm_id' => $listing->farm_id,
            'species_id' => $listing->species_id,
            'size_grade_id' => $listing->size_grade_id,
            'requested_quantity_kg' => $qty,
            'target_unit_price' => $targetPrice,
            'needed_by_date' => $neededByDate,
            'expires_at' => $now->copy()->addDays(7),
            'note' => $note,
            'status' => $status->value,
            'sent_at' => $now,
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
     *   trader1: User,
     *   trader2: User,
     *   farm1: Farm,
     *   farm2: Farm,
     *   listing1: SupplyListing
     * }
     */
    private function createMarketplaceFixture(): array
    {
        $this->seed(CatalogSeeder::class);

        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $sizeGrade = SizeGrade::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $farmer1 = $this->createUser(RoleCode::Farmer, 'rfq-detail-farmer1@example.test');
        $farmer2 = $this->createUser(RoleCode::Farmer, 'rfq-detail-farmer2@example.test');
        $trader1 = $this->createUser(RoleCode::Trader, 'rfq-detail-trader1@example.test');
        $trader2 = $this->createUser(RoleCode::Trader, 'rfq-detail-trader2@example.test');

        TraderProfile::query()->create([
            'user_id' => $trader1->id,
            'business_name' => 'Vựa hải sản Sông Cầu 1',
            'address' => 'Quy Nhơn, Bình Định',
            'note' => 'Thu mua tôm hùm',
        ]);

        $farm1 = new Farm([
            'name' => 'Hộ nuôi Xuân Đài 1',
            'representative_name' => 'Nguyễn Văn Một',
            'phone' => '0905111222',
            'address' => 'Số 12 Bến Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm1->owner_user_id = $farmer1->id;
        $farm1->verification_status = FarmVerificationStatus::Verified;
        $farm1->save();

        $farm2 = new Farm([
            'name' => 'Hộ nuôi Xuân Đài 2',
            'representative_name' => 'Nguyễn Văn Hai',
            'phone' => '0905333444',
            'address' => 'Số 34 Bến Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm2->owner_user_id = $farmer2->id;
        $farm2->verification_status = FarmVerificationStatus::Verified;
        $farm2->save();

        $raft1 = new Raft([
            'code' => 'BE-DET-01',
            'name' => 'Bè bí mật tọa độ',
            'area_id' => $area->id,
            'latitude' => 13.4512345,
            'longitude' => 109.2234567,
        ]);
        $raft1->farm_id = $farm1->id;
        $raft1->status = RaftStatus::Active;
        $raft1->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft1->save();

        $listing1 = new SupplyListing([
            'raft_id' => $raft1->id,
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm xanh loại 1 - Farm 1',
            'reference_price' => 1420000,
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing1->farm_id = $farm1->id;
        $listing1->area_id = $area->id;
        $listing1->status = SupplyListingStatus::Open;
        $listing1->published_at = now()->subDay();
        $listing1->save();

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
            'listing1' => $listing1,
        ];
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
        return $user->createToken('test-rfq-detail-token')->plainTextToken;
    }
}
