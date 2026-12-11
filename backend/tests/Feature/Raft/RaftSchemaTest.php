<?php

declare(strict_types=1);

namespace Tests\Feature\Raft;

use App\Enums\FarmVerificationStatus;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Farm;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class RaftSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_rafts_table_columns_defaults_and_indexes_match_schema(): void
    {
        $this->assertTrue(Schema::hasTable('rafts'));
        $this->assertTrue(Schema::hasColumns('rafts', [
            'id',
            'farm_id',
            'code',
            'name',
            'area_id',
            'latitude',
            'longitude',
            'location_visibility',
            'status',
            'note',
            'created_at',
            'updated_at',
            'deleted_at',
        ]));

        /** @var list<object{COLUMN_NAME: string, DATA_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null, NUMERIC_PRECISION: int|string|null, NUMERIC_SCALE: int|string|null}> $columns */
        $columns = DB::select(
            'SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT, NUMERIC_PRECISION, NUMERIC_SCALE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'rafts']
        );

        $columnMap = [];
        foreach ($columns as $column) {
            $columnMap[$column->COLUMN_NAME] = $column;
        }

        $this->assertSame('NO', strtoupper($columnMap['location_visibility']->IS_NULLABLE));
        $this->assertSame('area_only', $columnMap['location_visibility']->COLUMN_DEFAULT);

        $this->assertSame('NO', strtoupper($columnMap['status']->IS_NULLABLE));
        $this->assertSame('active', $columnMap['status']->COLUMN_DEFAULT);

        $this->assertSame('decimal', strtolower($columnMap['latitude']->DATA_TYPE));
        $this->assertSame(10, (int) $columnMap['latitude']->NUMERIC_PRECISION);
        $this->assertSame(7, (int) $columnMap['latitude']->NUMERIC_SCALE);
        $this->assertSame('YES', strtoupper($columnMap['latitude']->IS_NULLABLE));

        $this->assertSame('decimal', strtolower($columnMap['longitude']->DATA_TYPE));
        $this->assertSame(10, (int) $columnMap['longitude']->NUMERIC_PRECISION);
        $this->assertSame(7, (int) $columnMap['longitude']->NUMERIC_SCALE);
        $this->assertSame('YES', strtoupper($columnMap['longitude']->IS_NULLABLE));

        /** @var list<object{INDEX_NAME: string, NON_UNIQUE: int|string}> $indexes */
        $indexes = DB::select(
            'SELECT INDEX_NAME, NON_UNIQUE
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'rafts']
        );

        $indexMap = [];
        foreach ($indexes as $index) {
            $indexMap[$index->INDEX_NAME] = (int) $index->NON_UNIQUE;
        }

        $this->assertArrayHasKey('uq_rafts_farm_code', $indexMap);
        $this->assertSame(0, $indexMap['uq_rafts_farm_code']);
        $this->assertArrayHasKey('idx_rafts_area', $indexMap);
    }

    public function test_rafts_defaults_location_visibility_to_area_only_and_status_to_active(): void
    {
        $this->assertTrue(Schema::hasTable('rafts'));

        [$farm, $areaId] = $this->createFarmAndArea('default-raft@example.test');

        $raftId = DB::table('rafts')->insertGetId([
            'farm_id' => $farm->id,
            'code' => 'BE-01',
            'area_id' => $areaId,
        ]);

        $row = DB::table('rafts')->where('id', $raftId)->first();

        $this->assertNotNull($row);
        $this->assertSame('area_only', $row->location_visibility);
        $this->assertSame('active', $row->status);
        $this->assertNull($row->latitude);
        $this->assertNull($row->longitude);
    }

    public function test_rafts_unique_code_is_scoped_per_farm(): void
    {
        $this->assertTrue(Schema::hasTable('rafts'));

        [$farmA, $areaId] = $this->createFarmAndArea('unique-a@example.test');
        [$farmB] = $this->createFarmAndArea('unique-b@example.test');

        DB::table('rafts')->insert([
            'farm_id' => $farmA->id,
            'code' => 'BE-01',
            'area_id' => $areaId,
        ]);

        DB::table('rafts')->insert([
            'farm_id' => $farmB->id,
            'code' => 'BE-01',
            'area_id' => $areaId,
        ]);

        $this->assertSame(2, DB::table('rafts')->where('code', 'BE-01')->count());

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('uq_rafts_farm_code');

        DB::table('rafts')->insert([
            'farm_id' => $farmA->id,
            'code' => 'BE-01',
            'area_id' => $areaId,
        ]);
    }

    public function test_rafts_farm_id_enforces_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('rafts'));

        $this->seed(CatalogSeeder::class);
        $areaId = (int) Area::query()->where('code', 'PHUONG_XUAN_DAI')->value('id');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_rafts_farm');

        DB::table('rafts')->insert([
            'farm_id' => 999999999,
            'code' => 'BE-ORPHAN',
            'area_id' => $areaId,
        ]);
    }

    public function test_rafts_area_id_enforces_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('rafts'));

        [$farm] = $this->createFarmAndArea('fk-area@example.test');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_rafts_area');

        DB::table('rafts')->insert([
            'farm_id' => $farm->id,
            'code' => 'BE-BAD-AREA',
            'area_id' => 999999999,
        ]);
    }

    public function test_rafts_check_constraint_rejects_invalid_location_visibility(): void
    {
        $this->assertTrue(Schema::hasTable('rafts'));

        [$farm, $areaId] = $this->createFarmAndArea('ck-vis@example.test');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_rafts_vis');

        DB::table('rafts')->insert([
            'farm_id' => $farm->id,
            'code' => 'BE-VIS',
            'area_id' => $areaId,
            'latitude' => 13.45,
            'longitude' => 109.22,
            'location_visibility' => 'public',
        ]);
    }

    public function test_rafts_check_constraint_rejects_invalid_status(): void
    {
        $this->assertTrue(Schema::hasTable('rafts'));

        [$farm, $areaId] = $this->createFarmAndArea('ck-status@example.test');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_rafts_status');

        DB::table('rafts')->insert([
            'farm_id' => $farm->id,
            'code' => 'BE-STATUS',
            'area_id' => $areaId,
            'status' => 'deleted',
        ]);
    }

    public function test_rafts_check_constraint_exact_visibility_requires_coordinates(): void
    {
        $this->assertTrue(Schema::hasTable('rafts'));

        [$farm, $areaId] = $this->createFarmAndArea('ck-exact@example.test');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_rafts_exact');

        DB::table('rafts')->insert([
            'farm_id' => $farm->id,
            'code' => 'BE-EXACT-NULL',
            'area_id' => $areaId,
            'latitude' => null,
            'longitude' => null,
            'location_visibility' => 'exact',
        ]);
    }

    /**
     * @return array{0: Farm, 1: int}
     */
    private function createFarmAndArea(string $email): array
    {
        $this->seed(CatalogSeeder::class);
        $areaId = (int) Area::query()->where('code', 'PHUONG_XUAN_DAI')->value('id');

        $user = new User([
            'full_name' => 'Raft Schema Farmer',
            'email' => $email,
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()->where('code', RoleCode::Farmer->value)->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Schema Test',
            'representative_name' => 'Nguyễn Văn An',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);
        $farm->owner_user_id = $user->id;
        $farm->verification_status = FarmVerificationStatus::Unsubmitted;
        $farm->verified_at = null;
        $farm->save();

        return [$farm, $areaId];
    }
}
