<?php

declare(strict_types=1);

namespace Tests\Feature\Rfq;

use App\Enums\FarmVerificationStatus;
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

final class RfqSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_rfqs_columns_types_defaults_and_indexes_match_schema(): void
    {
        $this->assertTrue(Schema::hasTable('rfqs'));
        $this->assertTrue(Schema::hasColumns('rfqs', [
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
        ]));

        /** @var list<object{COLUMN_NAME: string, DATA_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null, CHARACTER_MAXIMUM_LENGTH: int|string|null, NUMERIC_PRECISION: int|string|null, NUMERIC_SCALE: int|string|null}> $columns */
        $columns = DB::select(
            'SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'rfqs']
        );

        $columnMap = [];
        foreach ($columns as $column) {
            $columnMap[$column->COLUMN_NAME] = $column;
        }

        $this->assertSame('varchar', strtolower($columnMap['code']->DATA_TYPE));
        $this->assertSame(30, (int) $columnMap['code']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('NO', strtoupper($columnMap['code']->IS_NULLABLE));

        $this->assertSame('smallint', strtolower($columnMap['species_id']->DATA_TYPE));
        $this->assertSame('NO', strtoupper($columnMap['species_id']->IS_NULLABLE));

        $this->assertSame('smallint', strtolower($columnMap['size_grade_id']->DATA_TYPE));
        $this->assertSame('YES', strtoupper($columnMap['size_grade_id']->IS_NULLABLE));

        $this->assertSame('decimal', strtolower($columnMap['requested_quantity_kg']->DATA_TYPE));
        $this->assertSame(12, (int) $columnMap['requested_quantity_kg']->NUMERIC_PRECISION);
        $this->assertSame(3, (int) $columnMap['requested_quantity_kg']->NUMERIC_SCALE);
        $this->assertSame('NO', strtoupper($columnMap['requested_quantity_kg']->IS_NULLABLE));

        $this->assertSame('decimal', strtolower($columnMap['target_unit_price']->DATA_TYPE));
        $this->assertSame(15, (int) $columnMap['target_unit_price']->NUMERIC_PRECISION);
        $this->assertSame(0, (int) $columnMap['target_unit_price']->NUMERIC_SCALE);
        $this->assertSame('YES', strtoupper($columnMap['target_unit_price']->IS_NULLABLE));

        $this->assertSame('date', strtolower($columnMap['needed_by_date']->DATA_TYPE));
        $this->assertSame('YES', strtoupper($columnMap['needed_by_date']->IS_NULLABLE));

        $this->assertSame('datetime', strtolower($columnMap['expires_at']->DATA_TYPE));
        $this->assertSame('YES', strtoupper($columnMap['expires_at']->IS_NULLABLE));

        $this->assertSame('varchar', strtolower($columnMap['note']->DATA_TYPE));
        $this->assertSame(1000, (int) $columnMap['note']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('YES', strtoupper($columnMap['note']->IS_NULLABLE));

        $this->assertSame('varchar', strtolower($columnMap['status']->DATA_TYPE));
        $this->assertSame(15, (int) $columnMap['status']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('NO', strtoupper($columnMap['status']->IS_NULLABLE));
        $this->assertSame('new', $columnMap['status']->COLUMN_DEFAULT);

        $this->assertSame('datetime', strtolower($columnMap['sent_at']->DATA_TYPE));
        $this->assertSame('YES', strtoupper($columnMap['sent_at']->IS_NULLABLE));

        /** @var list<object{INDEX_NAME: string, COLUMN_NAME: string, NON_UNIQUE: int|string, SEQ_IN_INDEX: int|string}> $indexes */
        $indexes = DB::select(
            'SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE, SEQ_IN_INDEX
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
             ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [DB::getDatabaseName(), 'rfqs']
        );

        $indexCols = [];
        $indexNonUnique = [];
        foreach ($indexes as $index) {
            $indexCols[$index->INDEX_NAME][] = $index->COLUMN_NAME;
            $indexNonUnique[$index->INDEX_NAME] = (int) $index->NON_UNIQUE;
        }

        $this->assertSame(['code'], $indexCols['uq_rfq_code'] ?? []);
        $this->assertSame(0, $indexNonUnique['uq_rfq_code'] ?? null);
        $this->assertSame(['buyer_id', 'status', 'created_at'], $indexCols['idx_rfq_buyer'] ?? []);
        $this->assertSame(['seller_farm_id', 'status', 'created_at'], $indexCols['idx_rfq_seller'] ?? []);
        $this->assertSame(['listing_id'], $indexCols['idx_rfq_listing'] ?? []);
    }

    public function test_rfqs_foreign_keys_exist_and_match_referenced_tables(): void
    {
        $this->assertTrue(Schema::hasTable('rfqs'));

        /** @var list<object{CONSTRAINT_NAME: string, COLUMN_NAME: string, REFERENCED_TABLE_NAME: string, REFERENCED_COLUMN_NAME: string}> $fks */
        $fks = DB::select(
            'SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [DB::getDatabaseName(), 'rfqs']
        );

        $fkMap = [];
        foreach ($fks as $fk) {
            $fkMap[$fk->CONSTRAINT_NAME] = [
                'column' => $fk->COLUMN_NAME,
                'table' => $fk->REFERENCED_TABLE_NAME,
                'ref_column' => $fk->REFERENCED_COLUMN_NAME,
            ];
        }

        $this->assertSame(['column' => 'listing_id', 'table' => 'supply_listings', 'ref_column' => 'id'], $fkMap['fk_rfq_listing'] ?? null);
        $this->assertSame(['column' => 'buyer_id', 'table' => 'users', 'ref_column' => 'id'], $fkMap['fk_rfq_buyer'] ?? null);
        $this->assertSame(['column' => 'seller_farm_id', 'table' => 'farms', 'ref_column' => 'id'], $fkMap['fk_rfq_farm'] ?? null);
        $this->assertSame(['column' => 'species_id', 'table' => 'lobster_species', 'ref_column' => 'id'], $fkMap['fk_rfq_species'] ?? null);
        $this->assertSame(['column' => 'size_grade_id', 'table' => 'size_grades', 'ref_column' => 'id'], $fkMap['fk_rfq_size'] ?? null);
    }

    public function test_rfqs_defaults_status_to_new_preserves_decimals_and_enforces_unique_code(): void
    {
        $this->assertTrue(Schema::hasTable('rfqs'));

        $fixture = $this->createBaseFixture();

        $id = DB::table('rfqs')->insertGetId([
            'code' => 'RFQ-20261216-ABC123',
            'listing_id' => $fixture['listing']->id,
            'buyer_id' => $fixture['buyer']->id,
            'seller_farm_id' => $fixture['farm']->id,
            'species_id' => $fixture['species']->id,
            'size_grade_id' => null,
            'requested_quantity_kg' => '125.375',
            'target_unit_price' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var object{status: string, requested_quantity_kg: string, size_grade_id: int|null, target_unit_price: string|null}|null $row */
        $row = DB::table('rfqs')->where('id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame('new', $row->status);
        $this->assertSame('125.375', $row->requested_quantity_kg);
        $this->assertNull($row->size_grade_id);
        $this->assertNull($row->target_unit_price);

        $this->expectException(QueryException::class);
        DB::table('rfqs')->insert([
            'code' => 'RFQ-20261216-ABC123',
            'listing_id' => $fixture['listing']->id,
            'buyer_id' => $fixture['buyer']->id,
            'seller_farm_id' => $fixture['farm']->id,
            'species_id' => $fixture['species']->id,
            'size_grade_id' => $fixture['sizeGrade']->id,
            'requested_quantity_kg' => '10.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validStatusesProvider(): array
    {
        return [
            'new' => ['new'],
            'sent' => ['sent'],
            'responding' => ['responding'],
            'quoted' => ['quoted'],
            'accepted' => ['accepted'],
            'rejected' => ['rejected'],
            'expired' => ['expired'],
            'cancelled' => ['cancelled'],
        ];
    }

    #[DataProvider('validStatusesProvider')]
    public function test_rfqs_accepts_all_eight_valid_statuses(string $status): void
    {
        $this->assertTrue(Schema::hasTable('rfqs'));
        $fixture = $this->createBaseFixture();

        $id = DB::table('rfqs')->insertGetId([
            'code' => 'RFQ-20261216-'.strtoupper(substr(md5($status), 0, 6)),
            'listing_id' => $fixture['listing']->id,
            'buyer_id' => $fixture['buyer']->id,
            'seller_farm_id' => $fixture['farm']->id,
            'species_id' => $fixture['species']->id,
            'size_grade_id' => $fixture['sizeGrade']->id,
            'requested_quantity_kg' => '25.000',
            'target_unit_price' => 1500000,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertDatabaseHas('rfqs', ['id' => $id, 'status' => $status]);
    }

    public function test_rfqs_check_constraint_rejects_invalid_status(): void
    {
        $this->assertTrue(Schema::hasTable('rfqs'));
        $fixture = $this->createBaseFixture();

        $this->expectException(QueryException::class);
        DB::table('rfqs')->insert([
            'code' => 'RFQ-20261216-BADSTS',
            'listing_id' => $fixture['listing']->id,
            'buyer_id' => $fixture['buyer']->id,
            'seller_farm_id' => $fixture['farm']->id,
            'species_id' => $fixture['species']->id,
            'size_grade_id' => $fixture['sizeGrade']->id,
            'requested_quantity_kg' => '10.000',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidQuantitiesProvider(): array
    {
        return [
            'zero' => ['0.000'],
            'negative' => ['-5.500'],
        ];
    }

    #[DataProvider('invalidQuantitiesProvider')]
    public function test_rfqs_check_constraint_rejects_non_positive_requested_quantity(string $qty): void
    {
        $this->assertTrue(Schema::hasTable('rfqs'));
        $fixture = $this->createBaseFixture();

        $this->expectException(QueryException::class);
        DB::table('rfqs')->insert([
            'code' => 'RFQ-20261216-BADQTY',
            'listing_id' => $fixture['listing']->id,
            'buyer_id' => $fixture['buyer']->id,
            'seller_farm_id' => $fixture['farm']->id,
            'species_id' => $fixture['species']->id,
            'size_grade_id' => $fixture['sizeGrade']->id,
            'requested_quantity_kg' => $qty,
            'status' => 'sent',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function invalidTargetPricesProvider(): array
    {
        return [
            'zero' => [0],
            'negative' => [-100000],
        ];
    }

    #[DataProvider('invalidTargetPricesProvider')]
    public function test_rfqs_check_constraint_rejects_non_positive_target_unit_price(int $price): void
    {
        $this->assertTrue(Schema::hasTable('rfqs'));
        $fixture = $this->createBaseFixture();

        $this->expectException(QueryException::class);
        DB::table('rfqs')->insert([
            'code' => 'RFQ-20261216-BADPRC',
            'listing_id' => $fixture['listing']->id,
            'buyer_id' => $fixture['buyer']->id,
            'seller_farm_id' => $fixture['farm']->id,
            'species_id' => $fixture['species']->id,
            'size_grade_id' => $fixture['sizeGrade']->id,
            'requested_quantity_kg' => '20.000',
            'target_unit_price' => $price,
            'status' => 'sent',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_rfqs_foreign_key_rejects_non_existent_listing(): void
    {
        $this->assertTrue(Schema::hasTable('rfqs'));
        $fixture = $this->createBaseFixture();

        $this->expectException(QueryException::class);
        DB::table('rfqs')->insert([
            'code' => 'RFQ-20261216-BADFK1',
            'listing_id' => 9999999,
            'buyer_id' => $fixture['buyer']->id,
            'seller_farm_id' => $fixture['farm']->id,
            'species_id' => $fixture['species']->id,
            'size_grade_id' => $fixture['sizeGrade']->id,
            'requested_quantity_kg' => '20.000',
            'status' => 'sent',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array{buyer: User, farm: Farm, listing: SupplyListing, species: LobsterSpecies, sizeGrade: SizeGrade}
     */
    private function createBaseFixture(): array
    {
        $this->seed(CatalogSeeder::class);

        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $sizeGrade = SizeGrade::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $farmerRole = Role::query()->where('code', RoleCode::Farmer->value)->firstOrFail();
        $traderRole = Role::query()->where('code', RoleCode::Trader->value)->firstOrFail();

        $farmer = new User([
            'full_name' => 'Hộ nuôi Schema RFQ',
            'email' => 'rfq-schema-farmer@example.test',
            'phone' => '0905100001',
            'password' => 'Password123!',
        ]);
        $farmer->role_id = $farmerRole->id;
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $buyer = new User([
            'full_name' => 'Thương lái Schema RFQ',
            'email' => 'rfq-schema-trader@example.test',
            'phone' => '0905100002',
            'password' => 'Password123!',
        ]);
        $buyer->role_id = $traderRole->id;
        $buyer->status = UserStatus::Active;
        $buyer->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Xuân Đài Schema',
            'representative_name' => 'Nguyễn Văn A',
            'phone' => '0905100001',
            'address' => 'Phường Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->save();

        $listing = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm xanh loại 1 Sông Cầu',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now();
        $listing->save();

        return [
            'buyer' => $buyer,
            'farm' => $farm,
            'listing' => $listing,
            'species' => $species,
            'sizeGrade' => $sizeGrade,
        ];
    }
}
