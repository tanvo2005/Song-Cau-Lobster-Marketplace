<?php

declare(strict_types=1);

namespace Tests\Feature\Farm;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class FarmSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_farms_table_columns_defaults_and_indexes_match_schema(): void
    {
        $this->assertTrue(Schema::hasTable('farms'));
        $this->assertTrue(Schema::hasColumns('farms', [
            'id',
            'owner_user_id',
            'name',
            'representative_name',
            'phone',
            'address',
            'area_id',
            'description',
            'verification_status',
            'verified_at',
            'created_at',
            'updated_at',
            'deleted_at',
        ]));

        /** @var object{IS_NULLABLE: string, COLUMN_DEFAULT: string|null}|null $verifColumn */
        $verifColumn = DB::selectOne(
            'SELECT IS_NULLABLE, COLUMN_DEFAULT
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [DB::getDatabaseName(), 'farms', 'verification_status']
        );

        $this->assertNotNull($verifColumn);
        $this->assertSame('NO', strtoupper($verifColumn->IS_NULLABLE));
        $this->assertSame('unsubmitted', $verifColumn->COLUMN_DEFAULT);

        /** @var list<object{INDEX_NAME: string, NON_UNIQUE: int|string}> $indexes */
        $indexes = DB::select(
            'SELECT INDEX_NAME, NON_UNIQUE
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'farms']
        );

        $indexMap = [];
        foreach ($indexes as $index) {
            $indexMap[$index->INDEX_NAME] = (int) $index->NON_UNIQUE;
        }

        $this->assertArrayHasKey('uq_farms_owner', $indexMap);
        $this->assertSame(0, $indexMap['uq_farms_owner']);
        $this->assertArrayHasKey('idx_farms_area', $indexMap);
        $this->assertArrayHasKey('idx_farms_verif', $indexMap);
    }

    public function test_farms_defaults_verification_status_to_unsubmitted_and_verified_at_to_null(): void
    {
        $this->assertTrue(Schema::hasTable('farms'));

        $farmer = $this->createFarmer('default-status@example.test');
        $areaId = $this->seedDefaultAreaId();

        $farmId = DB::table('farms')->insertGetId([
            'owner_user_id' => $farmer->id,
            'name' => 'Hộ nuôi Xuân Đài',
            'representative_name' => 'Nguyễn Văn An',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);

        $row = DB::table('farms')->where('id', $farmId)->first();

        $this->assertNotNull($row);
        $this->assertSame('unsubmitted', $row->verification_status);
        $this->assertNull($row->verified_at);
    }

    public function test_farms_owner_user_id_enforces_unique_constraint(): void
    {
        $this->assertTrue(Schema::hasTable('farms'));

        $farmer = $this->createFarmer('unique-owner@example.test');
        $areaId = $this->seedDefaultAreaId();

        DB::table('farms')->insert([
            'owner_user_id' => $farmer->id,
            'name' => 'Hộ nuôi Thứ Nhất',
            'representative_name' => 'Nguyễn Văn A',
            'phone' => '0905123456',
            'address' => 'Thôn 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('uq_farms_owner');

        DB::table('farms')->insert([
            'owner_user_id' => $farmer->id,
            'name' => 'Hộ nuôi Thứ Hai',
            'representative_name' => 'Nguyễn Văn A',
            'phone' => '0905123456',
            'address' => 'Thôn 2, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);
    }

    public function test_farms_owner_user_id_enforces_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('farms'));

        $areaId = $this->seedDefaultAreaId();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_farms_owner');

        DB::table('farms')->insert([
            'owner_user_id' => 999999999,
            'name' => 'Hộ nuôi Không Chủ',
            'representative_name' => 'Nguyễn Văn B',
            'phone' => '0905123456',
            'address' => 'Thôn 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);
    }

    public function test_farms_area_id_enforces_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('farms'));

        $farmer = $this->createFarmer('fk-area@example.test');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_farms_area');

        DB::table('farms')->insert([
            'owner_user_id' => $farmer->id,
            'name' => 'Hộ nuôi Khu Vực Ảo',
            'representative_name' => 'Nguyễn Văn C',
            'phone' => '0905123456',
            'address' => 'Thôn 1, Sông Cầu',
            'area_id' => 999999999,
        ]);
    }

    public function test_farms_verification_status_check_constraint_enforces_allowed_values(): void
    {
        $this->assertTrue(Schema::hasTable('farms'));

        $areaId = $this->seedDefaultAreaId();

        foreach (['unsubmitted', 'pending', 'verified', 'rejected'] as $index => $status) {
            $farmer = $this->createFarmer(sprintf('verif-%d@example.test', $index));

            DB::table('farms')->insert([
                'owner_user_id' => $farmer->id,
                'name' => 'Hộ nuôi '.$status,
                'representative_name' => 'Đại diện '.$index,
                'phone' => '0905123456',
                'address' => 'Địa chỉ '.$index.', Phường Xuân Đài',
                'area_id' => $areaId,
                'verification_status' => $status,
            ]);
        }

        $this->assertSame(4, DB::table('farms')->count());

        $invalidFarmer = $this->createFarmer('verif-invalid@example.test');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_farms_verif');

        DB::table('farms')->insert([
            'owner_user_id' => $invalidFarmer->id,
            'name' => 'Hộ nuôi Trạng Thái Sai',
            'representative_name' => 'Nguyễn Văn Sai',
            'phone' => '0905123456',
            'address' => 'Thôn 3, Phường Xuân Đài',
            'area_id' => $areaId,
            'verification_status' => 'approved',
        ]);
    }

    private function seedDefaultAreaId(): int
    {
        $this->seed(CatalogSeeder::class);

        return (int) Area::query()
            ->where('code', 'PHUONG_XUAN_DAI')
            ->value('id');
    }

    private function createFarmer(string $email): User
    {
        $user = new User([
            'full_name' => 'Hộ nuôi Schema Test',
            'email' => $email,
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()
            ->where('code', RoleCode::Farmer->value)
            ->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }
}
