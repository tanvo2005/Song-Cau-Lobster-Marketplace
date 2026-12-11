<?php

declare(strict_types=1);

namespace Tests\Feature\Supply;

use App\Enums\FarmVerificationStatus;
use App\Enums\RaftLocationVisibility;
use App\Enums\RaftStatus;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Farm;
use App\Models\LobsterSpecies;
use App\Models\Raft;
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SupplyListingSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_supply_listings_columns_types_defaults_and_indexes_match_schema(): void
    {
        $this->assertTrue(Schema::hasTable('supply_listings'));
        $this->assertTrue(Schema::hasColumns('supply_listings', [
            'id',
            'farm_id',
            'raft_id',
            'species_id',
            'size_grade_id',
            'area_id',
            'title',
            'description',
            'reference_price',
            'expected_quantity_kg',
            'available_quantity_kg',
            'expected_harvest_date',
            'status',
            'rejected_reason',
            'published_at',
            'closed_at',
            'created_at',
            'updated_at',
            'deleted_at',
        ]));

        /** @var list<object{COLUMN_NAME: string, DATA_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null, NUMERIC_PRECISION: int|string|null, NUMERIC_SCALE: int|string|null}> $columns */
        $columns = DB::select(
            'SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT, NUMERIC_PRECISION, NUMERIC_SCALE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'supply_listings']
        );

        $columnMap = [];
        foreach ($columns as $column) {
            $columnMap[$column->COLUMN_NAME] = $column;
        }

        $this->assertSame('YES', strtoupper($columnMap['raft_id']->IS_NULLABLE));
        $this->assertSame('decimal', strtolower($columnMap['reference_price']->DATA_TYPE));
        $this->assertSame(15, (int) $columnMap['reference_price']->NUMERIC_PRECISION);
        $this->assertSame(0, (int) $columnMap['reference_price']->NUMERIC_SCALE);
        $this->assertSame('YES', strtoupper($columnMap['reference_price']->IS_NULLABLE));

        $this->assertSame('decimal', strtolower($columnMap['expected_quantity_kg']->DATA_TYPE));
        $this->assertSame(12, (int) $columnMap['expected_quantity_kg']->NUMERIC_PRECISION);
        $this->assertSame(3, (int) $columnMap['expected_quantity_kg']->NUMERIC_SCALE);
        $this->assertSame('NO', strtoupper($columnMap['expected_quantity_kg']->IS_NULLABLE));

        $this->assertSame('decimal', strtolower($columnMap['available_quantity_kg']->DATA_TYPE));
        $this->assertSame(12, (int) $columnMap['available_quantity_kg']->NUMERIC_PRECISION);
        $this->assertSame(3, (int) $columnMap['available_quantity_kg']->NUMERIC_SCALE);
        $this->assertSame('NO', strtoupper($columnMap['available_quantity_kg']->IS_NULLABLE));

        $this->assertSame('NO', strtoupper($columnMap['status']->IS_NULLABLE));
        $this->assertSame('draft', $columnMap['status']->COLUMN_DEFAULT);
        $this->assertSame('YES', strtoupper($columnMap['deleted_at']->IS_NULLABLE));

        /** @var list<object{INDEX_NAME: string, COLUMN_NAME: string, INDEX_TYPE: string, SEQ_IN_INDEX: int|string}> $indexes */
        $indexes = DB::select(
            'SELECT INDEX_NAME, COLUMN_NAME, INDEX_TYPE, SEQ_IN_INDEX
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
             ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [DB::getDatabaseName(), 'supply_listings']
        );

        $indexCols = [];
        $indexTypes = [];
        foreach ($indexes as $index) {
            $indexCols[$index->INDEX_NAME][] = $index->COLUMN_NAME;
            $indexTypes[$index->INDEX_NAME] = strtoupper($index->INDEX_TYPE);
        }

        $this->assertSame(['status', 'species_id', 'size_grade_id', 'area_id'], $indexCols['idx_listing_search'] ?? []);
        $this->assertSame(['status', 'available_quantity_kg'], $indexCols['idx_listing_qty'] ?? []);
        $this->assertSame(['farm_id', 'status'], $indexCols['idx_listing_farm'] ?? []);
        $this->assertSame(['title', 'description'], $indexCols['ft_listing_text'] ?? []);
        $this->assertSame('FULLTEXT', $indexTypes['ft_listing_text'] ?? null);

        /** @var object{'Create Table': string}|null $createTable */
        $createTable = DB::selectOne('SHOW CREATE TABLE supply_listings');
        $this->assertNotNull($createTable);
        $ddl = strtolower($createTable->{'Create Table'});
        $this->assertStringContainsString('with parser `ngram`', $ddl);
    }

    public function test_supply_listings_defaults_status_to_draft_and_preserves_decimal_values(): void
    {
        $this->assertTrue(Schema::hasTable('supply_listings'));

        $base = $this->validListingRow();
        unset($base['status']);
        $base['expected_quantity_kg'] = '123456789.125';
        $base['available_quantity_kg'] = '0.005';
        $base['reference_price'] = '1450000';

        $id = DB::table('supply_listings')->insertGetId($base);
        $row = DB::table('supply_listings')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame('draft', $row->status);
        $this->assertSame('123456789.125', (string) $row->expected_quantity_kg);
        $this->assertSame('0.005', (string) $row->available_quantity_kg);
        $this->assertSame('1450000', (string) $row->reference_price);
    }

    #[DataProvider('foreignKeyProvider')]
    public function test_supply_listings_enforces_all_five_foreign_keys(
        string $column,
        string $expectedConstraint,
    ): void {
        $this->assertTrue(Schema::hasTable('supply_listings'));

        $row = $this->validListingRow();
        $row[$column] = $column === 'species_id' || $column === 'size_grade_id' ? 65000 : 999999999;

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage($expectedConstraint);

        DB::table('supply_listings')->insert($row);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function foreignKeyProvider(): array
    {
        return [
            'farm_id' => ['farm_id', 'fk_listing_farm'],
            'raft_id' => ['raft_id', 'fk_listing_raft'],
            'species_id' => ['species_id', 'fk_listing_species'],
            'size_grade_id' => ['size_grade_id', 'fk_listing_size'],
            'area_id' => ['area_id', 'fk_listing_area'],
        ];
    }

    public function test_supply_listings_check_constraint_rejects_invalid_status(): void
    {
        $this->assertTrue(Schema::hasTable('supply_listings'));

        $row = $this->validListingRow();
        $row['status'] = 'published';

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_listing_status');

        DB::table('supply_listings')->insert($row);
    }

    #[DataProvider('invalidQtyConstraintProvider')]
    public function test_supply_listings_check_constraint_enforces_quantity_bounds(
        string $expectedQty,
        string $availableQty,
    ): void {
        $this->assertTrue(Schema::hasTable('supply_listings'));

        $row = $this->validListingRow();
        $row['expected_quantity_kg'] = $expectedQty;
        $row['available_quantity_kg'] = $availableQty;

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_listing_qty');

        DB::table('supply_listings')->insert($row);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidQtyConstraintProvider(): array
    {
        return [
            'zero expected' => ['0.000', '0.000'],
            'negative expected' => ['-1.000', '0.000'],
            'negative available' => ['10.000', '-0.001'],
        ];
    }

    public function test_supply_listings_check_constraint_rejects_negative_reference_price(): void
    {
        $this->assertTrue(Schema::hasTable('supply_listings'));

        $row = $this->validListingRow();
        $row['reference_price'] = '-1';

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_listing_price');

        DB::table('supply_listings')->insert($row);
    }

    /**
     * @return array<string, mixed>
     */
    private function validListingRow(): array
    {
        $this->seed(CatalogSeeder::class);

        $areaId = (int) Area::query()->where('code', 'PHUONG_XUAN_DAI')->value('id');
        $speciesId = (int) LobsterSpecies::query()->where('code', 'TOM_HUM_XANH')->value('id');
        $sizeId = (int) SizeGrade::query()->where('code', 'G300_399')->value('id');

        $user = new User([
            'full_name' => 'Supply Schema Farmer',
            'email' => 'supply-schema-'.uniqid().'@example.test',
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()->where('code', RoleCode::Farmer->value)->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Supply Schema',
            'representative_name' => 'Nguyễn Văn A',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);
        $farm->owner_user_id = $user->id;
        $farm->verification_status = FarmVerificationStatus::Unsubmitted;
        $farm->verified_at = null;
        $farm->save();

        $raft = new Raft([
            'code' => 'BE-01',
            'name' => 'Bè 01',
            'area_id' => $areaId,
        ]);
        $raft->farm_id = $farm->id;
        $raft->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft->status = RaftStatus::Active;
        $raft->save();

        return [
            'farm_id' => $farm->id,
            'raft_id' => $raft->id,
            'species_id' => $speciesId,
            'size_grade_id' => $sizeId,
            'area_id' => $areaId,
            'title' => 'Tôm hùm xanh cỡ 300-399g tươi sống',
            'description' => 'Thu hoạch tại bè Xuân Đài',
            'reference_price' => '1200000',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
            'expected_harvest_date' => '2026-12-20',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
