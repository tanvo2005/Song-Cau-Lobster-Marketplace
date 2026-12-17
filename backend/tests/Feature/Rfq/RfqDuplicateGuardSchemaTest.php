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
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RfqDuplicateGuardSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_rfqs_has_generated_active_buyer_listing_key_column_and_unique_index_matching_enum(): void
    {
        $this->assertTrue(Schema::hasColumn('rfqs', 'active_buyer_listing_key'));

        /** @var object{DATA_TYPE: string, CHARACTER_MAXIMUM_LENGTH: int|string|null, IS_NULLABLE: string, EXTRA: string, GENERATION_EXPRESSION: string|null}|null $column */
        $column = DB::selectOne(
            'SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA, GENERATION_EXPRESSION
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [DB::getDatabaseName(), 'rfqs', 'active_buyer_listing_key']
        );

        $this->assertNotNull($column);
        $this->assertSame('varchar', strtolower($column->DATA_TYPE));
        $this->assertSame(45, (int) $column->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('YES', strtoupper($column->IS_NULLABLE));
        $this->assertStringContainsString('STORED GENERATED', strtoupper($column->EXTRA));

        // Đối chiếu biểu thức cột sinh trong DB với RfqStatus::activeValues()
        $expression = (string) ($column->GENERATION_EXPRESSION ?? '');
        $this->assertNotSame('', $expression);
        $this->assertSame(1, preg_match('/\bin\s*\(([^)]+)\)/i', $expression, $inClauseMatch));
        $normalizedInClause = str_replace("\\'", "'", $inClauseMatch[1]);
        preg_match_all("/'([a-z_]+)'/i", $normalizedInClause, $statusMatches);

        $dbActiveStatuses = array_map('strtolower', $statusMatches[1]);
        $enumActiveStatuses = RfqStatus::activeValues();

        sort($dbActiveStatuses);
        $sortedEnumStatuses = $enumActiveStatuses;
        sort($sortedEnumStatuses);

        $this->assertSame(['quoted', 'responding', 'sent'], $sortedEnumStatuses);
        $this->assertSame($sortedEnumStatuses, $dbActiveStatuses);

        /** @var list<object{COLUMN_NAME: string, NON_UNIQUE: int|string}> $indexes */
        $indexes = DB::select(
            'SELECT COLUMN_NAME, NON_UNIQUE
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [DB::getDatabaseName(), 'rfqs', 'uq_rfq_active_buyer_listing']
        );

        $this->assertCount(1, $indexes);
        $this->assertSame('active_buyer_listing_key', $indexes[0]->COLUMN_NAME);
        $this->assertSame(0, (int) $indexes[0]->NON_UNIQUE);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function activeStatusPairsProvider(): array
    {
        return [
            'sent + sent' => ['sent', 'sent'],
            'sent + quoted' => ['sent', 'quoted'],
            'quoted + responding' => ['quoted', 'responding'],
            'responding + sent' => ['responding', 'sent'],
        ];
    }

    #[DataProvider('activeStatusPairsProvider')]
    public function test_unique_generated_column_rejects_second_active_rfq_for_same_buyer_and_listing(
        string $firstStatus,
        string $secondStatus,
    ): void {
        $ctx = $this->createFixture();

        $firstId = $this->insertRawRfq($ctx['buyer1']->id, $ctx['listing1']->id, $ctx['farm']->id, $ctx['species']->id, $firstStatus, 'ACT001');

        $this->assertSame(
            $ctx['buyer1']->id.':'.$ctx['listing1']->id,
            DB::table('rfqs')->where('id', $firstId)->value('active_buyer_listing_key')
        );

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('uq_rfq_active_buyer_listing');

        $this->insertRawRfq($ctx['buyer1']->id, $ctx['listing1']->id, $ctx['farm']->id, $ctx['species']->id, $secondStatus, 'ACT002');
    }

    public function test_same_rfq_can_transition_between_active_statuses_without_unique_violation(): void
    {
        $ctx = $this->createFixture();
        $expectedKey = $ctx['buyer1']->id.':'.$ctx['listing1']->id;

        $rfqId = $this->insertRawRfq($ctx['buyer1']->id, $ctx['listing1']->id, $ctx['farm']->id, $ctx['species']->id, 'sent', 'TRN001');
        $this->assertSame($expectedKey, DB::table('rfqs')->where('id', $rfqId)->value('active_buyer_listing_key'));

        DB::table('rfqs')->where('id', $rfqId)->update(['status' => 'quoted']);
        $this->assertSame($expectedKey, DB::table('rfqs')->where('id', $rfqId)->value('active_buyer_listing_key'));

        DB::table('rfqs')->where('id', $rfqId)->update(['status' => 'responding']);
        $this->assertSame($expectedKey, DB::table('rfqs')->where('id', $rfqId)->value('active_buyer_listing_key'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonActiveStatusesProvider(): array
    {
        return [
            'new' => ['new'],
            'accepted' => ['accepted'],
            'rejected' => ['rejected'],
            'expired' => ['expired'],
            'cancelled' => ['cancelled'],
        ];
    }

    #[DataProvider('nonActiveStatusesProvider')]
    public function test_non_active_statuses_produce_null_key_and_allow_multiple_rows_and_new_active_rfq(string $nonActiveStatus): void
    {
        $ctx = $this->createFixture();

        $firstId = $this->insertRawRfq($ctx['buyer1']->id, $ctx['listing1']->id, $ctx['farm']->id, $ctx['species']->id, $nonActiveStatus, 'NON001');
        $secondId = $this->insertRawRfq($ctx['buyer1']->id, $ctx['listing1']->id, $ctx['farm']->id, $ctx['species']->id, $nonActiveStatus, 'NON002');

        $this->assertNull(DB::table('rfqs')->where('id', $firstId)->value('active_buyer_listing_key'));
        $this->assertNull(DB::table('rfqs')->where('id', $secondId)->value('active_buyer_listing_key'));

        $activeId = $this->insertRawRfq($ctx['buyer1']->id, $ctx['listing1']->id, $ctx['farm']->id, $ctx['species']->id, 'sent', 'NON003');
        $this->assertSame(
            $ctx['buyer1']->id.':'.$ctx['listing1']->id,
            DB::table('rfqs')->where('id', $activeId)->value('active_buyer_listing_key')
        );
    }

    public function test_active_rfq_becoming_terminal_releases_unique_key_for_subsequent_active_rfq(): void
    {
        $ctx = $this->createFixture();

        $firstId = $this->insertRawRfq($ctx['buyer1']->id, $ctx['listing1']->id, $ctx['farm']->id, $ctx['species']->id, 'sent', 'REL001');
        DB::table('rfqs')->where('id', $firstId)->update(['status' => 'cancelled']);

        $this->assertNull(DB::table('rfqs')->where('id', $firstId)->value('active_buyer_listing_key'));

        $secondId = $this->insertRawRfq($ctx['buyer1']->id, $ctx['listing1']->id, $ctx['farm']->id, $ctx['species']->id, 'sent', 'REL002');
        $this->assertGreaterThan($firstId, $secondId);
    }

    public function test_different_buyers_or_different_listings_can_have_active_rfqs_simultaneously(): void
    {
        $ctx = $this->createFixture();

        $id1 = $this->insertRawRfq($ctx['buyer1']->id, $ctx['listing1']->id, $ctx['farm']->id, $ctx['species']->id, 'sent', 'DIF001');
        $id2 = $this->insertRawRfq($ctx['buyer2']->id, $ctx['listing1']->id, $ctx['farm']->id, $ctx['species']->id, 'sent', 'DIF002');
        $id3 = $this->insertRawRfq($ctx['buyer1']->id, $ctx['listing2']->id, $ctx['farm']->id, $ctx['species']->id, 'sent', 'DIF003');

        $this->assertSame($ctx['buyer1']->id.':'.$ctx['listing1']->id, DB::table('rfqs')->where('id', $id1)->value('active_buyer_listing_key'));
        $this->assertSame($ctx['buyer2']->id.':'.$ctx['listing1']->id, DB::table('rfqs')->where('id', $id2)->value('active_buyer_listing_key'));
        $this->assertSame($ctx['buyer1']->id.':'.$ctx['listing2']->id, DB::table('rfqs')->where('id', $id3)->value('active_buyer_listing_key'));
    }

    private function insertRawRfq(
        int $buyerId,
        int $listingId,
        int $farmId,
        int $speciesId,
        string $status,
        string $suffix,
    ): int {
        $now = now();

        return DB::table('rfqs')->insertGetId([
            'code' => 'RFQ-20261217-'.$suffix,
            'listing_id' => $listingId,
            'buyer_id' => $buyerId,
            'seller_farm_id' => $farmId,
            'species_id' => $speciesId,
            'size_grade_id' => null,
            'requested_quantity_kg' => '20.000',
            'target_unit_price' => 1400000,
            'status' => $status,
            'sent_at' => $now,
            'expires_at' => $now->copy()->addDays(7),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @return array{buyer1: User, buyer2: User, farm: Farm, listing1: SupplyListing, listing2: SupplyListing, species: LobsterSpecies}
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
            'full_name' => 'Hộ nuôi Guard Schema',
            'email' => 'rfq-dup-schema-farmer@example.test',
            'phone' => '0905300001',
            'password' => 'Password123!',
        ]);
        $farmer->role_id = $farmerRole->id;
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $buyer1 = new User([
            'full_name' => 'Thương lái 1',
            'email' => 'rfq-dup-schema-trader1@example.test',
            'phone' => '0905300002',
            'password' => 'Password123!',
        ]);
        $buyer1->role_id = $traderRole->id;
        $buyer1->status = UserStatus::Active;
        $buyer1->save();

        $buyer2 = new User([
            'full_name' => 'Thương lái 2',
            'email' => 'rfq-dup-schema-trader2@example.test',
            'phone' => '0905300003',
            'password' => 'Password123!',
        ]);
        $buyer2->role_id = $traderRole->id;
        $buyer2->status = UserStatus::Active;
        $buyer2->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Xuân Đài Guard',
            'representative_name' => 'Nguyễn Văn Guard',
            'phone' => '0905300001',
            'address' => 'Phường Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->save();

        $listing1 = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm xanh loại 1 - Lô 1',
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
            'title' => 'Tôm hùm xanh loại 1 - Lô 2',
            'expected_quantity_kg' => '120.000',
            'available_quantity_kg' => '90.000',
        ]);
        $listing2->farm_id = $farm->id;
        $listing2->area_id = $area->id;
        $listing2->status = SupplyListingStatus::Open;
        $listing2->published_at = now();
        $listing2->save();

        return [
            'buyer1' => $buyer1,
            'buyer2' => $buyer2,
            'farm' => $farm,
            'listing1' => $listing1,
            'listing2' => $listing2,
            'species' => $species,
        ];
    }
}
