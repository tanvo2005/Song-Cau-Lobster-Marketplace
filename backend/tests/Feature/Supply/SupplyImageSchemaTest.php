<?php

declare(strict_types=1);

namespace Tests\Feature\Supply;

use App\Enums\FarmVerificationStatus;
use App\Enums\RoleCode;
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
use Tests\TestCase;

final class SupplyImageSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_supply_images_columns_types_defaults_and_index_match_schema(): void
    {
        $this->assertTrue(Schema::hasTable('supply_images'));
        $this->assertTrue(Schema::hasColumns('supply_images', [
            'id',
            'listing_id',
            'url',
            'cloudinary_public_id',
            'sort_order',
            'is_cover',
            'created_at',
        ]));
        $this->assertFalse(Schema::hasColumn('supply_images', 'updated_at'));

        /** @var list<object{COLUMN_NAME: string, DATA_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null, CHARACTER_MAXIMUM_LENGTH: int|string|null}> $columns */
        $columns = DB::select(
            'SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_MAXIMUM_LENGTH
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'supply_images']
        );

        $columnMap = [];
        foreach ($columns as $column) {
            $columnMap[$column->COLUMN_NAME] = $column;
        }

        $this->assertSame('bigint', strtolower($columnMap['listing_id']->DATA_TYPE));
        $this->assertSame('NO', strtoupper($columnMap['listing_id']->IS_NULLABLE));

        $this->assertSame('varchar', strtolower($columnMap['url']->DATA_TYPE));
        $this->assertSame(500, (int) $columnMap['url']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('NO', strtoupper($columnMap['url']->IS_NULLABLE));

        $this->assertSame('varchar', strtolower($columnMap['cloudinary_public_id']->DATA_TYPE));
        $this->assertSame(255, (int) $columnMap['cloudinary_public_id']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('YES', strtoupper($columnMap['cloudinary_public_id']->IS_NULLABLE));

        $this->assertSame('smallint', strtolower($columnMap['sort_order']->DATA_TYPE));
        $this->assertSame('NO', strtoupper($columnMap['sort_order']->IS_NULLABLE));
        $this->assertSame('0', (string) $columnMap['sort_order']->COLUMN_DEFAULT);

        $this->assertSame('tinyint', strtolower($columnMap['is_cover']->DATA_TYPE));
        $this->assertSame('NO', strtoupper($columnMap['is_cover']->IS_NULLABLE));
        $this->assertSame('0', (string) $columnMap['is_cover']->COLUMN_DEFAULT);

        $this->assertSame('timestamp', strtolower($columnMap['created_at']->DATA_TYPE));
        $this->assertSame('YES', strtoupper($columnMap['created_at']->IS_NULLABLE));

        /** @var list<object{INDEX_NAME: string, COLUMN_NAME: string, SEQ_IN_INDEX: int|string}> $indexes */
        $indexes = DB::select(
            'SELECT INDEX_NAME, COLUMN_NAME, SEQ_IN_INDEX
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
             ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [DB::getDatabaseName(), 'supply_images']
        );

        $indexCols = [];
        foreach ($indexes as $index) {
            $indexCols[$index->INDEX_NAME][] = $index->COLUMN_NAME;
        }

        $this->assertSame(['listing_id', 'sort_order'], $indexCols['idx_simg_listing'] ?? []);
    }

    public function test_supply_images_enforces_foreign_key_defaults_and_on_delete_cascade(): void
    {
        $this->assertTrue(Schema::hasTable('supply_images'));

        /** @var object{CONSTRAINT_NAME: string, DELETE_RULE: string, REFERENCED_TABLE_NAME: string}|null $fk */
        $fk = DB::selectOne(
            'SELECT CONSTRAINT_NAME, DELETE_RULE, REFERENCED_TABLE_NAME
             FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
            [DB::getDatabaseName(), 'supply_images', 'fk_simg_listing']
        );

        $this->assertNotNull($fk);
        $this->assertSame('supply_listings', strtolower($fk->REFERENCED_TABLE_NAME));
        $this->assertSame('CASCADE', strtoupper($fk->DELETE_RULE));

        $listingId = $this->createListing();

        $imageId = DB::table('supply_images')->insertGetId([
            'listing_id' => $listingId,
            'url' => 'supply-images/'.$listingId.'/sample.jpg',
            'created_at' => now(),
        ]);

        $row = DB::table('supply_images')->where('id', $imageId)->first();
        $this->assertNotNull($row);
        $this->assertNull($row->cloudinary_public_id);
        $this->assertSame(0, (int) $row->sort_order);
        $this->assertSame(0, (int) $row->is_cover);

        DB::table('supply_listings')->where('id', $listingId)->delete();

        $this->assertSame(0, DB::table('supply_images')->where('id', $imageId)->count());
    }

    public function test_supply_images_foreign_key_rejects_nonexistent_listing(): void
    {
        $this->assertTrue(Schema::hasTable('supply_images'));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_simg_listing');

        DB::table('supply_images')->insert([
            'listing_id' => 999999999,
            'url' => 'supply-images/999999999/orphan.jpg',
            'created_at' => now(),
        ]);
    }

    public function test_supply_listing_images_relation_orders_by_sort_order_asc_then_id_asc(): void
    {
        $this->assertTrue(Schema::hasTable('supply_images'));
        $this->assertTrue(method_exists(SupplyListing::class, 'images'));

        $listingId = $this->createListing();
        $now = now();

        $imgSort2 = (int) DB::table('supply_images')->insertGetId([
            'listing_id' => $listingId,
            'url' => 'supply-images/'.$listingId.'/third.jpg',
            'sort_order' => 2,
            'is_cover' => 0,
            'created_at' => $now,
        ]);
        $imgSort0First = (int) DB::table('supply_images')->insertGetId([
            'listing_id' => $listingId,
            'url' => 'supply-images/'.$listingId.'/first.jpg',
            'sort_order' => 0,
            'is_cover' => 1,
            'created_at' => $now,
        ]);
        $imgSort0Second = (int) DB::table('supply_images')->insertGetId([
            'listing_id' => $listingId,
            'url' => 'supply-images/'.$listingId.'/second.jpg',
            'sort_order' => 0,
            'is_cover' => 0,
            'created_at' => $now,
        ]);

        $listing = SupplyListing::query()->with('images')->findOrFail($listingId);
        $orderedIds = $listing->images->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        $this->assertSame([$imgSort0First, $imgSort0Second, $imgSort2], $orderedIds);
    }

    private function createListing(): int
    {
        $this->seed(CatalogSeeder::class);

        $areaId = (int) Area::query()->where('code', 'PHUONG_XUAN_DAI')->value('id');
        $speciesId = (int) LobsterSpecies::query()->where('code', 'TOM_HUM_XANH')->value('id');
        $sizeId = (int) SizeGrade::query()->where('code', 'G300_399')->value('id');

        $user = new User([
            'full_name' => 'Supply Image Schema Farmer',
            'email' => 'simg-schema-'.uniqid().'@example.test',
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()->where('code', RoleCode::Farmer->value)->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Image Schema',
            'representative_name' => 'Nguyễn Văn B',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);
        $farm->owner_user_id = $user->id;
        $farm->verification_status = FarmVerificationStatus::Unsubmitted;
        $farm->verified_at = null;
        $farm->save();

        return (int) DB::table('supply_listings')->insertGetId([
            'farm_id' => $farm->id,
            'raft_id' => null,
            'species_id' => $speciesId,
            'size_grade_id' => $sizeId,
            'area_id' => $areaId,
            'title' => 'Tôm hùm xanh kiểm thử bảng ảnh',
            'description' => 'Mô tả mẫu',
            'reference_price' => '1200000',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
            'expected_harvest_date' => '2026-12-20',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
