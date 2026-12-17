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

final class RfqListApiTest extends TestCase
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
        $this->get(self::RFQ_ENDPOINT)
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
        $this->seed(CatalogSeeder::class);
        $user = $this->createUser($roleCode, 'rfq-list-forbidden-'.$roleCode->value.'@example.test');
        $token = $this->issueToken($user);

        $this->withToken($token)->get(self::RFQ_ENDPOINT)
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
        $user = $this->createUser($roleCode, 'rfq-list-'.$roleCode->value.'-'.$status->value.'@example.test', $status);
        $token = $this->issueToken($user);

        $this->withToken($token)->getJson(self::RFQ_ENDPOINT)
            ->assertForbidden()
            ->assertJsonStructure(['message']);
    }

    public function test_trader_only_sees_own_rfqs_ignores_client_scope_params_prevents_n_plus_one_and_hides_private_data(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $baseTime = Carbon::create(2026, 12, 17, 10, 0, 0, (string) config('app.timezone'));

        $rfqTrader1Accepted = $this->insertRfq(
            code: 'RFQ-20261217-T1ACC1',
            listing: $ctx['listing1'],
            buyer: $ctx['trader1'],
            status: RfqStatus::Accepted,
            qty: '45.500',
            targetPrice: 1450000,
            neededByDate: '2026-12-24',
            createdAt: $baseTime->copy()->addMinutes(2),
        );
        $rfqTrader1Sent = $this->insertRfq(
            code: 'RFQ-20261217-T1SNT1',
            listing: $ctx['listing2'],
            buyer: $ctx['trader1'],
            status: RfqStatus::Sent,
            qty: '20.000',
            targetPrice: null,
            neededByDate: null,
            createdAt: $baseTime->copy()->addMinute(),
        );
        // RFQ của trader2 không bao giờ được lọt vào kết quả của trader1
        $this->insertRfq(
            code: 'RFQ-20261217-T2SNT1',
            listing: $ctx['listing1'],
            buyer: $ctx['trader2'],
            status: RfqStatus::Sent,
            qty: '88.000',
            targetPrice: 1500000,
            neededByDate: '2026-12-25',
            createdAt: $baseTime->copy()->addMinutes(5),
        );

        $token1 = $this->issueToken($ctx['trader1']);

        Model::preventLazyLoading(true);

        // Cố tình gửi buyer_id / seller_farm_id / farm_id của người khác phải bị bỏ qua hoàn toàn
        $response = $this->withToken($token1)->getJson(
            self::RFQ_ENDPOINT.'?buyer_id='.$ctx['trader2']->id.'&seller_farm_id='.$ctx['farm2']->id.'&farm_id='.$ctx['farm2']->id
        );

        $response->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $rfqTrader1Accepted)
            ->assertJsonPath('data.0.code', 'RFQ-20261217-T1ACC1')
            ->assertJsonPath('data.0.status', 'accepted')
            ->assertJsonPath('data.0.requested_quantity_kg', '45.500')
            ->assertJsonPath('data.0.target_unit_price', 1450000)
            ->assertJsonPath('data.0.needed_by_date', '2026-12-24')
            ->assertJsonPath('data.0.viewer_side', 'buyer')
            ->assertJsonPath('data.0.turn', null)
            ->assertJsonPath('data.0.counterparty.type', 'seller_farm')
            ->assertJsonPath('data.0.counterparty.id', $ctx['farm1']->id)
            ->assertJsonPath('data.0.counterparty.name', $ctx['farm1']->name)
            ->assertJsonPath('data.0.counterparty.verification_status', 'verified')
            ->assertJsonPath('data.0.counterparty.area.id', $ctx['area']->id)
            ->assertJsonPath('data.0.listing.id', $ctx['listing1']->id)
            ->assertJsonPath('data.0.listing.area.id', $ctx['area']->id)
            ->assertJsonPath('data.0.species.id', $ctx['species']->id)
            ->assertJsonPath('data.0.size_grade.id', $ctx['sizeGrade']->id)
            ->assertJsonPath('data.1.id', $rfqTrader1Sent)
            ->assertJsonPath('data.1.viewer_side', 'buyer')
            ->assertJsonPath('data.1.turn', 'seller');

        // Tuyệt đối không lộ thông tin liên hệ (kể cả khi RFQ đã accepted — BR23), tọa độ bè hay cột nội bộ
        $rawBody = (string) $response->getContent();
        $this->assertStringNotContainsString('RFQ-20261217-T2SNT1', $rawBody);
        $this->assertStringNotContainsString('13.4512345', $rawBody);
        $this->assertStringNotContainsString('109.2234567', $rawBody);
        $this->assertStringNotContainsString('latitude', $rawBody);
        $this->assertStringNotContainsString('longitude', $rawBody);
        $this->assertStringNotContainsString('active_buyer_listing_key', $rawBody);
        $this->assertStringNotContainsString($ctx['farm1']->phone, $rawBody);
        $this->assertStringNotContainsString($ctx['farm1']->address, $rawBody);
        $this->assertStringNotContainsString($ctx['farmer1']->email ?? '', $rawBody);
        $this->assertStringNotContainsString($ctx['trader1']->phone, $rawBody);
        $this->assertArrayNotHasKey('phone', $response->json('data.0.counterparty'));
        $this->assertArrayNotHasKey('address', $response->json('data.0.counterparty'));
        $this->assertArrayNotHasKey('email', $response->json('data.0.counterparty'));
        $this->assertArrayNotHasKey('owner_user_id', $response->json('data.0.counterparty'));
        $this->assertArrayNotHasKey('raft', $response->json('data.0'));
        $this->assertArrayNotHasKey('raft_id', $response->json('data.0'));
    }

    public function test_farmer_only_sees_rfqs_for_own_farm_and_hides_buyer_private_contact_data(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $baseTime = Carbon::create(2026, 12, 17, 11, 0, 0, (string) config('app.timezone'));

        $rfqForFarm1 = $this->insertRfq(
            code: 'RFQ-20261217-FRM101',
            listing: $ctx['listing1'],
            buyer: $ctx['trader1'],
            status: RfqStatus::Accepted,
            qty: '30.250',
            targetPrice: 1400000,
            neededByDate: '2026-12-28',
            createdAt: $baseTime,
        );
        // RFQ thuộc farm2 không được xuất hiện với farmer1
        $this->insertRfq(
            code: 'RFQ-20261217-FRM201',
            listing: $ctx['listing2'],
            buyer: $ctx['trader2'],
            status: RfqStatus::Sent,
            qty: '15.000',
            targetPrice: null,
            neededByDate: null,
            createdAt: $baseTime->copy()->addMinutes(3),
        );

        $farmerToken = $this->issueToken($ctx['farmer1']);

        Model::preventLazyLoading(true);

        $response = $this->withToken($farmerToken)->getJson(
            self::RFQ_ENDPOINT.'?seller_farm_id='.$ctx['farm2']->id.'&buyer_id='.$ctx['trader2']->id
        );

        $response->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $rfqForFarm1)
            ->assertJsonPath('data.0.viewer_side', 'seller')
            ->assertJsonPath('data.0.turn', null)
            ->assertJsonPath('data.0.counterparty.type', 'buyer')
            ->assertJsonPath('data.0.counterparty.id', $ctx['trader1']->id)
            ->assertJsonPath('data.0.counterparty.full_name', $ctx['trader1']->full_name)
            ->assertJsonPath('data.0.counterparty.business_name', 'Vựa hải sản Sông Cầu 1');

        $rawBody = (string) $response->getContent();
        $this->assertStringNotContainsString('RFQ-20261217-FRM201', $rawBody);
        $this->assertStringNotContainsString($ctx['trader1']->phone, $rawBody);
        $this->assertStringNotContainsString($ctx['trader1']->email ?? '', $rawBody);
        $this->assertStringNotContainsString('Quy Nhơn, Bình Định', $rawBody);
        $this->assertStringNotContainsString('active_buyer_listing_key', $rawBody);
        $this->assertArrayNotHasKey('phone', $response->json('data.0.counterparty'));
        $this->assertArrayNotHasKey('email', $response->json('data.0.counterparty'));
        $this->assertArrayNotHasKey('address', $response->json('data.0.counterparty'));
    }

    public function test_farmer_without_farm_receives_200_empty_paginated_list(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $this->insertRfq(
            code: 'RFQ-20261217-EXST01',
            listing: $ctx['listing1'],
            buyer: $ctx['trader1'],
            status: RfqStatus::Sent,
            qty: '10.000',
            targetPrice: null,
            neededByDate: null,
            createdAt: now(),
        );

        $farmerWithoutFarm = $this->createUser(RoleCode::Farmer, 'rfq-list-nofarm@example.test');
        $token = $this->issueToken($farmerWithoutFarm);

        $this->withToken($token)->getJson(self::RFQ_ENDPOINT)
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.current_page', 1);
    }

    public function test_status_filter_supports_single_multi_comma_separated_whitespace_dedupe_and_turn_mapping_for_all_eight_statuses(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $base = Carbon::create(2026, 12, 17, 8, 0, 0, (string) config('app.timezone'));

        $expectedTurns = [
            'new' => null,
            'sent' => 'seller',
            'responding' => 'seller',
            'quoted' => 'buyer',
            'accepted' => null,
            'rejected' => null,
            'expired' => null,
            'cancelled' => null,
        ];

        $offset = 0;
        foreach (RfqStatus::cases() as $status) {
            $listing = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin '.$status->value);
            $this->insertRfq(
                code: 'RFQ-20261217-ST'.str_pad((string) $offset, 4, '0', STR_PAD_LEFT),
                listing: $listing,
                buyer: $ctx['trader1'],
                status: $status,
                qty: '12.000',
                targetPrice: null,
                neededByDate: null,
                createdAt: $base->copy()->addMinutes($offset),
            );
            $offset++;
        }

        $traderToken = $this->issueToken($ctx['trader1']);

        // Tất cả 8 trạng thái + kiểm tra chính xác trường turn
        $allResponse = $this->withToken($traderToken)->getJson(self::RFQ_ENDPOINT);
        $allResponse->assertOk()->assertJsonPath('meta.total', 8);

        $itemsByStatus = [];
        foreach ($allResponse->json('data') as $item) {
            $itemsByStatus[$item['status']] = $item;
        }
        foreach ($expectedTurns as $statusValue => $expectedTurn) {
            $this->assertArrayHasKey($statusValue, $itemsByStatus);
            $this->assertSame($expectedTurn, $itemsByStatus[$statusValue]['turn']);
        }

        // Lọc 1 trạng thái: quoted (tab "Đã có báo giá" của thương lái)
        $this->withToken($traderToken)->getJson(self::RFQ_ENDPOINT.'?status=quoted')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'quoted')
            ->assertJsonPath('data.0.turn', 'buyer');

        // Lọc nhiều trạng thái kèm khoảng trắng và trùng lặp: sent,responding (tab hộ nuôi cần phản hồi / thương lái chờ phản hồi)
        $multiResponse = $this->withToken($traderToken)->getJson(self::RFQ_ENDPOINT.'?status=%20sent%20,%20responding%20,%20sent%20');
        $multiResponse->assertOk()->assertJsonPath('meta.total', 2);
        $multiStatuses = array_column($multiResponse->json('data'), 'status');
        sort($multiStatuses);
        $this->assertSame(['responding', 'sent'], $multiStatuses);

        // Lọc nhóm kết thúc tiêu cực: rejected,cancelled,expired
        $closedResponse = $this->withToken($traderToken)->getJson(self::RFQ_ENDPOINT.'?status=rejected,cancelled,expired');
        $closedResponse->assertOk()->assertJsonPath('meta.total', 3);
        $closedStatuses = array_column($closedResponse->json('data'), 'status');
        sort($closedStatuses);
        $this->assertSame(['cancelled', 'expired', 'rejected'], $closedStatuses);

        // Chuỗi status toàn khoảng trắng coi như không lọc
        $this->withToken($traderToken)->getJson(self::RFQ_ENDPOINT.'?status=%20%20')
            ->assertOk()
            ->assertJsonPath('meta.total', 8);
    }

    public function test_listing_id_filter_scopes_within_authenticated_user_and_never_leaks_other_users_rfqs(): void
    {
        $ctx = $this->createMarketplaceFixture();

        $rfq1 = $this->insertRfq('RFQ-20261217-LS0001', $ctx['listing1'], $ctx['trader1'], RfqStatus::Sent, '10.000', null, null, now());
        $this->insertRfq('RFQ-20261217-LS0002', $ctx['listing2'], $ctx['trader1'], RfqStatus::Sent, '10.000', null, null, now()->addMinute());
        $this->insertRfq('RFQ-20261217-LS0003', $ctx['listing2'], $ctx['trader2'], RfqStatus::Sent, '10.000', null, null, now()->addMinutes(2));

        $token1 = $this->issueToken($ctx['trader1']);

        $this->withToken($token1)->getJson(self::RFQ_ENDPOINT.'?listing_id='.$ctx['listing1']->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $rfq1);

        // Lọc listing_id không có RFQ của mình -> 200 danh sách rỗng
        Auth::forgetGuards();
        $token2 = $this->issueToken($ctx['trader2']);
        $this->withToken($token2)->getJson(self::RFQ_ENDPOINT.'?listing_id='.$ctx['listing1']->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_list_orders_deterministically_by_created_at_desc_id_desc_and_paginates_properly(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $sameSecond = Carbon::create(2026, 12, 17, 12, 0, 0, (string) config('app.timezone'));

        $createdIds = [];
        for ($i = 1; $i <= 25; $i++) {
            $listing = $this->createOpenListing($ctx['farm1'], $ctx['area'], $ctx['species'], $ctx['sizeGrade'], 'Tin phân trang #'.$i);
            // 5 bản ghi đầu có cùng created_at để kiểm tie-breaker id DESC
            $timestamp = $i <= 5 ? $sameSecond->copy()->addHour() : $sameSecond->copy()->addMinutes($i);
            $createdIds[$i] = $this->insertRfq(
                code: 'RFQ-20261217-PG'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                listing: $listing,
                buyer: $ctx['trader1'],
                status: RfqStatus::Sent,
                qty: '10.000',
                targetPrice: null,
                neededByDate: null,
                createdAt: $timestamp,
            );
        }

        $token = $this->issueToken($ctx['trader1']);

        // Mặc định per_page = 20
        $page1 = $this->withToken($token)->getJson(self::RFQ_ENDPOINT);
        $page1->assertOk()
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(20, 'data');

        // 5 bản ghi đầu (cùng timestamp mới nhất) phải đứng đầu theo thứ tự id DESC: #5, #4, #3, #2, #1
        $topFiveIds = array_slice(array_column($page1->json('data'), 'id'), 0, 5);
        $this->assertSame(
            [$createdIds[5], $createdIds[4], $createdIds[3], $createdIds[2], $createdIds[1]],
            $topFiveIds
        );

        // Trang 2 tùy chỉnh per_page = 10
        $this->withToken($token)->getJson(self::RFQ_ENDPOINT.'?per_page=10&page=3')
            ->assertOk()
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonCount(5, 'data');

        // Page vượt last_page trả 200 mảng rỗng
        $this->withToken($token)->getJson(self::RFQ_ENDPOINT.'?per_page=20&page=5')
            ->assertOk()
            ->assertJsonPath('meta.total', 25)
            ->assertJsonCount(0, 'data');
    }

    public function test_rfqs_remain_visible_when_listing_farm_or_buyer_is_soft_deleted(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $rfqId = $this->insertRfq('RFQ-20261217-DEL001', $ctx['listing1'], $ctx['trader1'], RfqStatus::Quoted, '15.000', 1350000, null, now());

        $traderToken = $this->issueToken($ctx['trader1']);
        $farmerToken = $this->issueToken($ctx['farmer1']);

        // Xóa mềm listing và farm (giữ nguyên quyền đăng nhập của trader1 và farmer1)
        $ctx['listing1']->delete();
        $ctx['farm1']->delete();

        Model::preventLazyLoading(true);

        // Thương lái vẫn thấy RFQ kèm thông tin listing & seller_farm đã xóa mềm
        $this->withToken($traderToken)->getJson(self::RFQ_ENDPOINT)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $rfqId)
            ->assertJsonPath('data.0.listing.id', $ctx['listing1']->id)
            ->assertJsonPath('data.0.counterparty.id', $ctx['farm1']->id);

        // Hộ nuôi vẫn thấy lịch sử RFQ thuộc hộ của mình dù farm đã xóa mềm, và vẫn thấy tên trader dù trader bị xóa mềm
        $ctx['trader1']->delete();
        Auth::forgetGuards();

        $this->withToken($farmerToken)->getJson(self::RFQ_ENDPOINT)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $rfqId)
            ->assertJsonPath('data.0.listing.id', $ctx['listing1']->id)
            ->assertJsonPath('data.0.counterparty.id', $ctx['trader1']->id)
            ->assertJsonPath('data.0.counterparty.full_name', $ctx['trader1']->full_name);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidQueryProvider(): array
    {
        return [
            'unknown status' => ['status=draft', 'status'],
            'multi status with one invalid' => ['status=sent,invalid_one', 'status'],
            'empty token between commas' => ['status=sent,,quoted', 'status'],
            'trailing comma in status' => ['status=sent,', 'status'],
            'leading comma in status' => ['status=,sent', 'status'],
            'non-integer listing_id' => ['listing_id=abc', 'listing_id'],
            'zero listing_id' => ['listing_id=0', 'listing_id'],
            'negative listing_id' => ['listing_id=-5', 'listing_id'],
            'page below 1' => ['page=0', 'page'],
            'non-integer page' => ['page=abc', 'page'],
            'per_page below 1' => ['per_page=0', 'per_page'],
            'per_page above 100' => ['per_page=101', 'per_page'],
            'non-integer per_page' => ['per_page=many', 'per_page'],
        ];
    }

    #[DataProvider('invalidQueryProvider')]
    public function test_invalid_query_parameters_return_422_json_without_accept_header(string $queryString, string $expectedErrorKey): void
    {
        $this->seed(CatalogSeeder::class);
        $trader = $this->createUser(RoleCode::Trader, 'rfq-list-invalid-query@example.test');
        $token = $this->issueToken($trader);

        $this->withToken($token)->get(self::RFQ_ENDPOINT.'?'.$queryString)
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors([$expectedErrorKey]);
    }

    public function test_rfq_list_rate_limit_returns_429_json(): void
    {
        config(['rfq.read_rate_limit_max_attempts' => 2]);

        $this->seed(CatalogSeeder::class);
        $trader = $this->createUser(RoleCode::Trader, 'rfq-list-ratelimit@example.test');
        $token = $this->issueToken($trader);

        $this->withToken($token)->getJson(self::RFQ_ENDPOINT)->assertOk();
        $this->withToken($token)->getJson(self::RFQ_ENDPOINT)->assertOk();
        $this->withToken($token)->get(self::RFQ_ENDPOINT)
            ->assertTooManyRequests()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    private function insertRfq(
        string $code,
        SupplyListing $listing,
        User $buyer,
        RfqStatus $status,
        string $qty,
        ?int $targetPrice,
        ?string $neededByDate,
        Carbon $createdAt,
    ): int {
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
            'expires_at' => $createdAt->copy()->addDays(7),
            'note' => 'Ghi chú thương lượng nội bộ',
            'status' => $status->value,
            'sent_at' => $createdAt,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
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
     *   listing1: SupplyListing,
     *   listing2: SupplyListing
     * }
     */
    private function createMarketplaceFixture(): array
    {
        $this->seed(CatalogSeeder::class);

        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $sizeGrade = SizeGrade::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $farmer1 = $this->createUser(RoleCode::Farmer, 'rfq-list-farmer1@example.test');
        $farmer2 = $this->createUser(RoleCode::Farmer, 'rfq-list-farmer2@example.test');
        $trader1 = $this->createUser(RoleCode::Trader, 'rfq-list-trader1@example.test');
        $trader2 = $this->createUser(RoleCode::Trader, 'rfq-list-trader2@example.test');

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
            'code' => 'BE-LIST-01',
            'name' => 'Bè bí mật tọa độ',
            'area_id' => $area->id,
            'latitude' => 13.4512345,
            'longitude' => 109.2234567,
        ]);
        $raft1->farm_id = $farm1->id;
        $raft1->status = RaftStatus::Active;
        $raft1->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft1->save();

        $listing1 = $this->createOpenListing($farm1, $area, $species, $sizeGrade, 'Tôm hùm xanh loại 1 - Farm 1', $raft1->id);
        $listing2 = $this->createOpenListing($farm2, $area, $species, $sizeGrade, 'Tôm hùm xanh loại 1 - Farm 2');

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
            'listing2' => $listing2,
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
        return $user->createToken('test-rfq-list-token')->plainTextToken;
    }
}
