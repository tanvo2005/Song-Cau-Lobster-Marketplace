<?php

declare(strict_types=1);

namespace Tests\Feature\Rfq;

use App\Enums\FarmVerificationStatus;
use App\Enums\RaftLocationVisibility;
use App\Enums\RaftStatus;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class RfqCreateApiTest extends TestCase
{
    use RefreshDatabase;

    private const RFQ_ENDPOINT = '/api/v1/rfqs';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    public function test_trader_can_create_rfq_on_open_listing_with_full_fields_derives_server_fields_writes_audit_and_hides_private_data(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 30, 0, (string) config('app.timezone')));

        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);
        $neededDate = now()->addDays(3)->format('Y-m-d');

        Model::preventLazyLoading(true);

        $response = $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '50.25',
            'size_grade_id' => $ctx['size1']->id,
            'target_unit_price' => 1380000,
            'needed_by_date' => $neededDate,
            'note' => '  Cần giao sáng sớm tại bến Xuân Đài, đóng thùng oxy  ',
            // Các trường nội bộ phải bị bỏ qua, không được ghi đè
            'code' => 'RFQ-FAKE-999999',
            'buyer_id' => $ctx['farmer']->id,
            'seller_farm_id' => 999999,
            'species_id' => $ctx['species2']->id,
            'status' => 'accepted',
            'sent_at' => '2020-01-01T00:00:00Z',
            'expires_at' => '2030-01-01T00:00:00Z',
        ]);

        $response->assertCreated()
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
                    'listing' => ['id', 'title', 'reference_price', 'available_quantity_kg', 'status'],
                    'species' => ['id', 'code', 'name'],
                    'size_grade' => ['id', 'code', 'name', 'min_weight_g', 'max_weight_g'],
                    'seller_farm' => ['id', 'name', 'verification_status', 'area' => ['id', 'code', 'name', 'level']],
                    'buyer' => ['id', 'full_name', 'business_name'],
                ],
                'message',
            ])
            ->assertJsonPath('data.listing_id', $ctx['listing']->id)
            ->assertJsonPath('data.buyer_id', $ctx['trader']->id)
            ->assertJsonPath('data.seller_farm_id', $ctx['farm']->id)
            ->assertJsonPath('data.species_id', $ctx['species1']->id)
            ->assertJsonPath('data.size_grade_id', $ctx['size1']->id)
            ->assertJsonPath('data.requested_quantity_kg', '50.250')
            ->assertJsonPath('data.target_unit_price', 1380000)
            ->assertJsonPath('data.needed_by_date', $neededDate)
            ->assertJsonPath('data.note', 'Cần giao sáng sớm tại bến Xuân Đài, đóng thùng oxy')
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.buyer.business_name', 'Vựa hải sản Biển Đông');

        $data = $response->json('data');
        $this->assertIsString($data['code']);
        $this->assertMatchesRegularExpression('/^RFQ-20261216-[A-Z0-9]{6}$/', $data['code']);
        $this->assertNotSame('RFQ-FAKE-999999', $data['code']);
        $this->assertSame('50.250', $data['requested_quantity_kg']);
        $this->assertSame(1380000, $data['target_unit_price']);

        $sentAt = Carbon::parse($data['sent_at']);
        $expiresAt = Carbon::parse($data['expires_at']);
        $this->assertTrue($sentAt->equalTo(now()));
        $this->assertTrue($expiresAt->equalTo(now()->addDays(7)));

        // Tuyệt đối không lộ tọa độ bè hoặc thông tin nhạy cảm
        $rawBody = (string) $response->getContent();
        $this->assertStringNotContainsString('13.4512345', $rawBody);
        $this->assertStringNotContainsString('109.2234567', $rawBody);
        $this->assertStringNotContainsString('latitude', $rawBody);
        $this->assertStringNotContainsString('longitude', $rawBody);
        $this->assertArrayNotHasKey('phone', $data['seller_farm']);
        $this->assertArrayNotHasKey('address', $data['seller_farm']);
        $this->assertArrayNotHasKey('owner_user_id', $data['seller_farm']);
        $this->assertArrayNotHasKey('email', $data['buyer']);
        $this->assertArrayNotHasKey('phone', $data['buyer']);

        // Ghi audit log trong cùng transaction
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $ctx['trader']->id,
            'action' => 'rfq.create',
            'entity_type' => 'rfq',
            'entity_id' => $data['id'],
        ]);
    }

    public function test_trader_can_create_rfq_with_minimal_payload_inheriting_listing_size_grade_and_trimming_blank_note(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);

        $response = $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => 30,
            'note' => '    ',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.size_grade_id', $ctx['size1']->id)
            ->assertJsonPath('data.requested_quantity_kg', '30.000')
            ->assertJsonPath('data.target_unit_price', null)
            ->assertJsonPath('data.needed_by_date', null)
            ->assertJsonPath('data.note', null)
            ->assertJsonPath('data.status', 'sent');
    }

    public function test_q9_rfq_validity_days_is_configurable_and_quotation_validity_defaults_to_three_days(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 8, 0, 0, (string) config('app.timezone')));

        $this->assertSame(7, (int) config('rfq.rfq_validity_days'));
        $this->assertSame(3, (int) config('rfq.quotation_validity_days'));

        config(['rfq.rfq_validity_days' => 14]);

        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);

        $response = $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '25.500',
        ]);

        $response->assertCreated();
        $expiresAt = Carbon::parse($response->json('data.expires_at'));
        $this->assertTrue($expiresAt->equalTo(now()->addDays(14)));
    }

    public function test_rfq_allows_requested_quantity_exceeding_listing_available_quantity_without_mutating_inventory(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);

        $response = $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '250.750', // listing available là 80.000
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.requested_quantity_kg', '250.750');

        $ctx['listing']->refresh();
        $this->assertSame('80.000', $ctx['listing']->available_quantity_kg);
    }

    public function test_unauthenticated_request_returns_401_json_even_without_accept_header(): void
    {
        $ctx = $this->createMarketplaceFixture();

        $this->post(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '10.000',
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
            'farmer' => [RoleCode::Farmer],
            'customer' => [RoleCode::Customer],
            'admin' => [RoleCode::Admin],
        ];
    }

    #[DataProvider('forbiddenRolesProvider')]
    public function test_non_trader_roles_receive_403_json(RoleCode $roleCode): void
    {
        $ctx = $this->createMarketplaceFixture();
        $user = $this->createUser($roleCode, 'rfq-role-'.$roleCode->value.'@example.test');
        $token = $this->issueToken($user);

        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '15.000',
        ])
            ->assertForbidden()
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
    public function test_inactive_trader_receives_403_json(UserStatus $status): void
    {
        $ctx = $this->createMarketplaceFixture();
        $trader = $this->createUser(RoleCode::Trader, 'rfq-'.$status->value.'@example.test', $status);
        $token = $this->issueToken($trader);

        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '15.000',
        ])
            ->assertForbidden()
            ->assertJsonStructure(['message']);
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
    public function test_creating_rfq_on_non_open_listing_returns_409(SupplyListingStatus $status): void
    {
        $ctx = $this->createMarketplaceFixture();
        $ctx['listing']->status = $status;
        $ctx['listing']->save();

        $token = $this->issueToken($ctx['trader']);

        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '15.000',
        ])
            ->assertConflict()
            ->assertJsonStructure(['message']);
    }

    public function test_creating_rfq_on_missing_soft_deleted_listing_or_soft_deleted_farm_returns_404(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);

        // Listing không tồn tại
        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => 9999999,
            'requested_quantity_kg' => '15.000',
        ])
            ->assertNotFound()
            ->assertJsonPath('message', 'Không tìm thấy dữ liệu yêu cầu.');

        // Listing đã xóa mềm
        $ctx['listing']->delete();
        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '15.000',
        ])
            ->assertNotFound()
            ->assertJsonPath('message', 'Không tìm thấy dữ liệu yêu cầu.');

        // Farm đã xóa mềm
        $ctx['listing']->restore();
        $ctx['farm']->delete();
        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '15.000',
        ])
            ->assertNotFound()
            ->assertJsonPath('message', 'Không tìm thấy dữ liệu yêu cầu.');
    }

    public function test_size_grade_validation_rejects_mismatched_inactive_or_non_existent_grade(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);

        // Khác với listing.size_grade_id (dù đang active) -> 422
        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '20.000',
            'size_grade_id' => $ctx['size2']->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['size_grade_id']);

        // Size grade inactive -> 422
        $inactiveSize = SizeGrade::query()->create([
            'code' => 'SIZE_INACTIVE_TEST',
            'name' => 'Hạng ngưng dùng',
            'min_weight_g' => 100,
            'max_weight_g' => 150,
            'sort_order' => 99,
            'is_active' => false,
        ]);

        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '20.000',
            'size_grade_id' => $inactiveSize->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['size_grade_id']);

        // Size grade không tồn tại -> 422
        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '20.000',
            'size_grade_id' => 99999,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['size_grade_id']);
    }

    public function test_needed_by_date_accepts_today_and_future_and_rejects_past_or_invalid_format(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 14, 0, 0, (string) config('app.timezone')));

        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);

        // Hôm nay -> hợp lệ
        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '10.000',
            'needed_by_date' => '2026-12-16',
        ])->assertCreated()
            ->assertJsonPath('data.needed_by_date', '2026-12-16');

        // Quá khứ -> 422
        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '10.000',
            'needed_by_date' => '2026-12-15',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['needed_by_date']);

        // Sai định dạng -> 422
        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '10.000',
            'needed_by_date' => '16/12/2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['needed_by_date']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPayloadProvider(): array
    {
        return [
            'missing listing_id' => [['requested_quantity_kg' => '10.000'], 'listing_id'],
            'non-integer listing_id' => [['listing_id' => 'abc', 'requested_quantity_kg' => '10.000'], 'listing_id'],
            'missing quantity' => [['listing_id' => 1], 'requested_quantity_kg'],
            'zero quantity' => [['listing_id' => 1, 'requested_quantity_kg' => '0'], 'requested_quantity_kg'],
            'zero decimal quantity' => [['listing_id' => 1, 'requested_quantity_kg' => '0.000'], 'requested_quantity_kg'],
            'negative quantity' => [['listing_id' => 1, 'requested_quantity_kg' => '-5.000'], 'requested_quantity_kg'],
            'too many decimals' => [['listing_id' => 1, 'requested_quantity_kg' => '12.3456'], 'requested_quantity_kg'],
            'overflow integer digits' => [['listing_id' => 1, 'requested_quantity_kg' => '1000000000'], 'requested_quantity_kg'],
            'zero target_unit_price' => [['listing_id' => 1, 'requested_quantity_kg' => '10.000', 'target_unit_price' => 0], 'target_unit_price'],
            'negative target_unit_price' => [['listing_id' => 1, 'requested_quantity_kg' => '10.000', 'target_unit_price' => -100], 'target_unit_price'],
            'decimal target_unit_price' => [['listing_id' => 1, 'requested_quantity_kg' => '10.000', 'target_unit_price' => 1500.5], 'target_unit_price'],
            'note over 1000 chars' => [['listing_id' => 1, 'requested_quantity_kg' => '10.000', 'note' => str_repeat('a', 1001)], 'note'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloadProvider')]
    public function test_invalid_payloads_return_422_json(array $payload, string $expectedErrorKey): void
    {
        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);

        if (($payload['listing_id'] ?? null) === 1) {
            $payload['listing_id'] = $ctx['listing']->id;
        }

        $this->withToken($token)->post(self::RFQ_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors([$expectedErrorKey]);
    }

    public function test_creating_multiple_rfqs_generates_unique_codes(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);
        $listings = [
            $ctx['listing'],
            $this->createAdditionalOpenListing($ctx['listing'], 'Tôm hùm xanh thương phẩm loại 1 - Lô 2'),
            $this->createAdditionalOpenListing($ctx['listing'], 'Tôm hùm xanh thương phẩm loại 1 - Lô 3'),
        ];

        $codes = [];
        for ($i = 0; $i < 3; $i++) {
            $res = $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
                'listing_id' => $listings[$i]->id,
                'requested_quantity_kg' => '10.000',
            ])->assertCreated();

            $codes[] = $res->json('data.code');
        }

        $this->assertCount(3, array_unique($codes));
    }

    public function test_rfq_creation_rolls_back_atomically_if_audit_log_write_fails(): void
    {
        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);

        AuditLog::creating(static function (): void {
            throw new RuntimeException('Simulated audit_logs failure');
        });

        try {
            $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
                'listing_id' => $ctx['listing']->id,
                'requested_quantity_kg' => '25.000',
            ])->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }

        $this->assertSame(0, DB::table('rfqs')->count());
    }

    public function test_rfq_creation_rate_limit_returns_429_json(): void
    {
        config(['rfq.create_rate_limit_max_attempts' => 2]);

        $ctx = $this->createMarketplaceFixture();
        $token = $this->issueToken($ctx['trader']);
        $listing2 = $this->createAdditionalOpenListing($ctx['listing'], 'Tôm hùm xanh thương phẩm loại 1 - Lô 2');
        $listing3 = $this->createAdditionalOpenListing($ctx['listing'], 'Tôm hùm xanh thương phẩm loại 1 - Lô 3');

        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing']->id,
            'requested_quantity_kg' => '12.000',
        ])->assertCreated();
        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $listing2->id,
            'requested_quantity_kg' => '12.000',
        ])->assertCreated();
        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $listing3->id,
            'requested_quantity_kg' => '12.000',
        ])
            ->assertTooManyRequests()
            ->assertJsonStructure(['message']);
    }

    /**
     * @return array{
     *   farmer: User,
     *   trader: User,
     *   farm: Farm,
     *   raft: Raft,
     *   listing: SupplyListing,
     *   species1: LobsterSpecies,
     *   species2: LobsterSpecies,
     *   size1: SizeGrade,
     *   size2: SizeGrade
     * }
     */
    private function createMarketplaceFixture(): array
    {
        $this->seed(CatalogSeeder::class);

        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->get();
        $sizes = SizeGrade::query()->where('is_active', true)->orderBy('id')->get();

        $farmer = $this->createUser(RoleCode::Farmer, 'rfq-farmer@example.test');
        $trader = $this->createUser(RoleCode::Trader, 'rfq-trader@example.test');

        TraderProfile::query()->create([
            'user_id' => $trader->id,
            'business_name' => 'Vựa hải sản Biển Đông',
            'address' => 'Quy Nhơn, Bình Định',
            'note' => 'Thu mua sỉ tôm hùm',
        ]);

        $farm = new Farm([
            'name' => 'Hộ nuôi Tôm hùm Xuân Đài',
            'representative_name' => 'Nguyễn Văn Hải',
            'phone' => '0905200001',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $area->id,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->verified_at = now()->subDays(5);
        $farm->save();

        $raft = new Raft([
            'code' => 'BE-RFQ-01',
            'name' => 'Bè số 1',
            'area_id' => $area->id,
            'latitude' => 13.4512345,
            'longitude' => 109.2234567,
        ]);
        $raft->farm_id = $farm->id;
        $raft->status = RaftStatus::Active;
        $raft->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft->save();

        $listing = new SupplyListing([
            'raft_id' => $raft->id,
            'species_id' => $species[0]->id,
            'size_grade_id' => $sizes[0]->id,
            'title' => 'Tôm hùm xanh thương phẩm loại 1',
            'description' => 'Hàng tươi sống thu hoạch trực tiếp tại bè',
            'reference_price' => 1420000,
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now()->subDay();
        $listing->save();

        return [
            'farmer' => $farmer,
            'trader' => $trader,
            'farm' => $farm,
            'raft' => $raft,
            'listing' => $listing,
            'species1' => $species[0],
            'species2' => $species[1],
            'size1' => $sizes[0],
            'size2' => $sizes[1],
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

    private function createAdditionalOpenListing(SupplyListing $template, string $title): SupplyListing
    {
        $listing = new SupplyListing([
            'raft_id' => $template->raft_id,
            'species_id' => $template->species_id,
            'size_grade_id' => $template->size_grade_id,
            'title' => $title,
            'description' => $template->description,
            'reference_price' => $template->reference_price,
            'expected_quantity_kg' => $template->expected_quantity_kg,
            'available_quantity_kg' => $template->available_quantity_kg,
        ]);
        $listing->farm_id = $template->farm_id;
        $listing->area_id = $template->area_id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now()->subDay();
        $listing->save();

        return $listing;
    }

    private function issueToken(User $user): string
    {
        return $user->createToken('test-rfq-token')->plainTextToken;
    }
}
