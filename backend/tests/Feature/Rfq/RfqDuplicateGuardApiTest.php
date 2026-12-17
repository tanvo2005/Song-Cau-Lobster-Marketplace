<?php

declare(strict_types=1);

namespace Tests\Feature\Rfq;

use App\Enums\FarmVerificationStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleCode;
use App\Enums\SupplyListingStatus;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Farm;
use App\Models\LobsterSpecies;
use App\Models\Rfq;
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RfqDuplicateGuardApiTest extends TestCase
{
    use RefreshDatabase;

    private const RFQ_ENDPOINT = '/api/v1/rfqs';

    protected function tearDown(): void
    {
        Rfq::flushEventListeners();

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: RfqStatus}>
     */
    public static function activeStatusesProvider(): array
    {
        return [
            'sent' => [RfqStatus::Sent],
            'responding' => [RfqStatus::Responding],
            'quoted' => [RfqStatus::Quoted],
        ];
    }

    #[DataProvider('activeStatusesProvider')]
    public function test_trader_receives_409_json_when_active_rfq_already_exists_for_same_listing(RfqStatus $existingStatus): void
    {
        $ctx = $this->createFixture();
        $token = $this->issueToken($ctx['trader1']);

        $firstResponse = $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing1']->id,
            'requested_quantity_kg' => '25.000',
        ])->assertCreated();

        $firstId = (int) $firstResponse->json('data.id');
        $firstCode = (string) $firstResponse->json('data.code');

        // Đảm bảo không lộ cột sinh nội bộ trong JSON 201
        $this->assertArrayNotHasKey('active_buyer_listing_key', $firstResponse->json('data'));

        if ($existingStatus !== RfqStatus::Sent) {
            DB::table('rfqs')->where('id', $firstId)->update(['status' => $existingStatus->value]);
        }

        $auditCountBefore = DB::table('audit_logs')->where('action', 'rfq.create')->count();

        // Gửi lại không cần header Accept vẫn phải trả 409 JSON tiếng Việt
        $secondResponse = $this->withToken($token)->post(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing1']->id,
            'requested_quantity_kg' => '30.000',
        ]);

        $secondResponse->assertConflict()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'message' => 'Bạn đã có yêu cầu báo giá đang hoạt động cho nguồn cung này.',
            ]);

        // Không tiết lộ id hay mã RFQ cũ, không tạo thêm dòng rfqs hay audit_logs
        $rawBody = (string) $secondResponse->getContent();
        $this->assertStringNotContainsString($firstCode, $rawBody);
        $this->assertSame(1, DB::table('rfqs')->count());
        $this->assertSame($auditCountBefore, DB::table('audit_logs')->where('action', 'rfq.create')->count());
    }

    /**
     * @return array<string, array{0: RfqStatus}>
     */
    public static function terminalStatusesProvider(): array
    {
        return [
            'accepted' => [RfqStatus::Accepted],
            'rejected' => [RfqStatus::Rejected],
            'expired' => [RfqStatus::Expired],
            'cancelled' => [RfqStatus::Cancelled],
        ];
    }

    #[DataProvider('terminalStatusesProvider')]
    public function test_trader_can_create_new_rfq_after_previous_rfq_reaches_terminal_status(RfqStatus $terminalStatus): void
    {
        $ctx = $this->createFixture();
        $token = $this->issueToken($ctx['trader1']);

        $firstId = (int) $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing1']->id,
            'requested_quantity_kg' => '20.000',
        ])->assertCreated()->json('data.id');

        DB::table('rfqs')->where('id', $firstId)->update(['status' => $terminalStatus->value]);

        $secondResponse = $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing1']->id,
            'requested_quantity_kg' => '35.500',
        ]);

        $secondResponse->assertCreated()
            ->assertJsonPath('data.listing_id', $ctx['listing1']->id)
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.requested_quantity_kg', '35.500');

        $this->assertNotSame($firstId, (int) $secondResponse->json('data.id'));
        $this->assertSame(2, DB::table('rfqs')->count());
    }

    public function test_same_trader_can_create_active_rfqs_on_different_listings(): void
    {
        $ctx = $this->createFixture();
        $token = $this->issueToken($ctx['trader1']);

        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing1']->id,
            'requested_quantity_kg' => '15.000',
        ])->assertCreated();

        $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing2']->id,
            'requested_quantity_kg' => '18.000',
        ])->assertCreated();

        $this->assertSame(2, DB::table('rfqs')->count());
    }

    public function test_different_traders_can_create_active_rfqs_on_same_listing(): void
    {
        $ctx = $this->createFixture();
        $token1 = $this->issueToken($ctx['trader1']);
        $token2 = $this->issueToken($ctx['trader2']);

        $this->withToken($token1)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing1']->id,
            'requested_quantity_kg' => '15.000',
        ])->assertCreated();

        Auth::forgetGuards();

        $this->withToken($token2)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing1']->id,
            'requested_quantity_kg' => '22.000',
        ])->assertCreated();

        $this->assertSame(2, DB::table('rfqs')->count());
    }

    public function test_database_unique_violation_fallback_maps_to_409_without_retrying_as_code_collision(): void
    {
        $ctx = $this->createFixture();
        $token = $this->issueToken($ctx['trader1']);

        $creatingCalls = 0;

        // Mô phỏng tranh chấp lọt qua kiểm tra ứng dụng: chèn trực tiếp 1 RFQ hoạt động ngay trước $rfq->save()
        // để kích hoạt ràng buộc thật uq_rfq_active_buyer_listing (MySQL 1062) trong DB.
        Rfq::creating(static function (Rfq $rfq) use (&$creatingCalls): void {
            $creatingCalls++;
            if ($creatingCalls === 1) {
                $now = now();
                DB::table('rfqs')->insert([
                    'code' => 'RFQ-20261217-RACE01',
                    'listing_id' => $rfq->listing_id,
                    'buyer_id' => $rfq->buyer_id,
                    'seller_farm_id' => $rfq->seller_farm_id,
                    'species_id' => $rfq->species_id,
                    'size_grade_id' => $rfq->size_grade_id,
                    'requested_quantity_kg' => '10.000',
                    'status' => RfqStatus::Sent->value,
                    'sent_at' => $now,
                    'expires_at' => $now->copy()->addDays(7),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        $response = $this->withToken($token)->postJson(self::RFQ_ENDPOINT, [
            'listing_id' => $ctx['listing1']->id,
            'requested_quantity_kg' => '15.000',
        ]);

        $response->assertConflict()
            ->assertExactJson([
                'message' => 'Bạn đã có yêu cầu báo giá đang hoạt động cho nguồn cung này.',
            ]);

        // Phải trả 409 ngay ở lần thử đầu tiên, không retry nhầm như trùng uq_rfq_code
        $this->assertSame(1, $creatingCalls);
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'rfq.create')->count());
    }

    /**
     * @return array{trader1: User, trader2: User, listing1: SupplyListing, listing2: SupplyListing}
     */
    private function createFixture(): array
    {
        $this->seed(CatalogSeeder::class);

        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $sizeGrade = SizeGrade::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $farmer = $this->createUser(RoleCode::Farmer, 'rfq-dup-api-farmer@example.test');
        $trader1 = $this->createUser(RoleCode::Trader, 'rfq-dup-api-trader1@example.test');
        $trader2 = $this->createUser(RoleCode::Trader, 'rfq-dup-api-trader2@example.test');

        $farm = new Farm([
            'name' => 'Hộ nuôi Xuân Đài Guard API',
            'representative_name' => 'Nguyễn Văn Bình',
            'phone' => '0905400001',
            'address' => 'Phường Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->save();

        $listing1 = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm xanh loại 1 - Tin 1',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing1->farm_id = $farm->id;
        $listing1->area_id = $area->id;
        $listing1->status = SupplyListingStatus::Open;
        $listing1->published_at = now();
        $listing1->save();

        $listing2 = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm xanh loại 1 - Tin 2',
            'expected_quantity_kg' => '150.000',
            'available_quantity_kg' => '120.000',
        ]);
        $listing2->farm_id = $farm->id;
        $listing2->area_id = $area->id;
        $listing2->status = SupplyListingStatus::Open;
        $listing2->published_at = now();
        $listing2->save();

        return [
            'trader1' => $trader1,
            'trader2' => $trader2,
            'listing1' => $listing1,
            'listing2' => $listing2,
        ];
    }

    private function createUser(RoleCode $roleCode, string $email): User
    {
        $role = Role::query()->where('code', $roleCode->value)->firstOrFail();

        $user = new User([
            'full_name' => 'Người dùng '.$roleCode->value,
            'email' => $email,
            'phone' => '0905'.(string) random_int(100000, 999999),
            'password' => 'Password123!',
        ]);
        $user->role_id = $role->id;
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }

    private function issueToken(User $user): string
    {
        return $user->createToken('test-rfq-dup-token')->plainTextToken;
    }
}
