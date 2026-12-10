<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use Database\Seeders\CatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CatalogSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_tables_and_columns_exist_with_expected_schema(): void
    {
        $this->assertTrue(Schema::hasTable('areas'));
        $this->assertTrue(Schema::hasColumns('areas', [
            'id',
            'parent_id',
            'code',
            'name',
            'level',
            'latitude',
            'longitude',
            'sort_order',
            'is_active',
        ]));

        $this->assertTrue(Schema::hasTable('lobster_species'));
        $this->assertTrue(Schema::hasColumns('lobster_species', [
            'id',
            'code',
            'name',
            'scientific_name',
            'description',
            'sort_order',
            'is_active',
        ]));

        $this->assertTrue(Schema::hasTable('size_grades'));
        $this->assertTrue(Schema::hasColumns('size_grades', [
            'id',
            'code',
            'name',
            'min_weight_g',
            'max_weight_g',
            'sort_order',
            'is_active',
        ]));

        /** @var object{DATA_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null}|null $sortOrderColumn */
        $sortOrderColumn = DB::selectOne(
            'SELECT DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [DB::getDatabaseName(), 'areas', 'sort_order']
        );

        $this->assertNotNull($sortOrderColumn);
        $this->assertSame('smallint', strtolower($sortOrderColumn->DATA_TYPE));
        $this->assertSame('NO', strtoupper($sortOrderColumn->IS_NULLABLE));
        $this->assertSame('0', (string) $sortOrderColumn->COLUMN_DEFAULT);
    }

    public function test_areas_sort_order_defaults_to_zero_when_omitted(): void
    {
        $id = DB::table('areas')->insertGetId([
            'code' => 'TEST_DEFAULT_ORDER',
            'name' => 'Khu vực mặc định',
            'level' => 'ward',
        ]);

        $sortOrder = DB::table('areas')->where('id', $id)->value('sort_order');

        $this->assertSame(0, (int) $sortOrder);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    #[DataProvider('uniqueCodeTablesProvider')]
    public function test_catalog_code_columns_enforce_uniqueness(string $table, array $row): void
    {
        DB::table($table)->insert($row);

        $this->expectException(QueryException::class);

        DB::table($table)->insert($row);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function uniqueCodeTablesProvider(): array
    {
        return [
            'areas duplicate code' => [
                'areas',
                [
                    'code' => 'DUP_AREA',
                    'name' => 'Khu vực trùng',
                    'level' => 'ward',
                    'sort_order' => 1,
                    'is_active' => 1,
                ],
            ],
            'lobster_species duplicate code' => [
                'lobster_species',
                [
                    'code' => 'DUP_SPECIES',
                    'name' => 'Loài trùng',
                    'sort_order' => 1,
                    'is_active' => 1,
                ],
            ],
            'size_grades duplicate code' => [
                'size_grades',
                [
                    'code' => 'DUP_SIZE',
                    'name' => 'Kích cỡ trùng',
                    'min_weight_g' => 200,
                    'max_weight_g' => 299,
                    'sort_order' => 1,
                    'is_active' => 1,
                ],
            ],
        ];
    }

    public function test_areas_parent_id_enforces_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('areas'));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_areas_parent');

        DB::table('areas')->insert([
            'parent_id' => 999999,
            'code' => 'ORPHAN_AREA',
            'name' => 'Khu vực không có cha',
            'level' => 'zone',
            'sort_order' => 1,
            'is_active' => 1,
        ]);
    }

    public function test_size_grades_check_constraint_rejects_invalid_weight_range(): void
    {
        DB::table('size_grades')->insert([
            [
                'code' => 'EQUAL_BOUND',
                'name' => 'Mốc bằng nhau',
                'min_weight_g' => 300,
                'max_weight_g' => 300,
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'code' => 'OPEN_UPPER',
                'name' => 'Mốc mở trên',
                'min_weight_g' => 2000,
                'max_weight_g' => null,
                'sort_order' => 2,
                'is_active' => 1,
            ],
        ]);

        $this->assertSame(2, DB::table('size_grades')->count());

        $this->expectException(QueryException::class);

        DB::table('size_grades')->insert([
            'code' => 'INVALID_RANGE',
            'name' => 'Khoảng sai',
            'min_weight_g' => 500,
            'max_weight_g' => 400,
            'sort_order' => 3,
            'is_active' => 1,
        ]);
    }

    public function test_catalog_seeder_populates_approved_s2_q1_data_idempotently(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->seed(CatalogSeeder::class);

        $areas = DB::table('areas')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => [
                'code' => $row->code,
                'name' => $row->name,
                'level' => $row->level,
                'parent_id' => $row->parent_id,
                'latitude' => $row->latitude,
                'longitude' => $row->longitude,
                'sort_order' => (int) $row->sort_order,
                'is_active' => (int) $row->is_active,
            ])
            ->all();

        $this->assertSame([
            [
                'code' => 'PHUONG_XUAN_DAI',
                'name' => 'Phường Xuân Đài',
                'level' => 'ward',
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'code' => 'PHUONG_SONG_CAU',
                'name' => 'Phường Sông Cầu',
                'level' => 'ward',
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 2,
                'is_active' => 1,
            ],
            [
                'code' => 'XA_XUAN_THO',
                'name' => 'Xã Xuân Thọ',
                'level' => 'ward',
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 3,
                'is_active' => 1,
            ],
            [
                'code' => 'XA_XUAN_CANH',
                'name' => 'Xã Xuân Cảnh',
                'level' => 'ward',
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 4,
                'is_active' => 1,
            ],
            [
                'code' => 'XA_XUAN_LOC',
                'name' => 'Xã Xuân Lộc',
                'level' => 'ward',
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 5,
                'is_active' => 1,
            ],
        ], $areas);

        $species = DB::table('lobster_species')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => [
                'code' => $row->code,
                'name' => $row->name,
                'scientific_name' => $row->scientific_name,
                'sort_order' => (int) $row->sort_order,
                'is_active' => (int) $row->is_active,
            ])
            ->all();

        $this->assertSame([
            [
                'code' => 'TOM_HUM_BONG',
                'name' => 'Tôm hùm bông',
                'scientific_name' => 'Panulirus ornatus',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'code' => 'TOM_HUM_XANH',
                'name' => 'Tôm hùm xanh',
                'scientific_name' => 'Panulirus homarus',
                'sort_order' => 2,
                'is_active' => 1,
            ],
        ], $species);

        $sizeGrades = DB::table('size_grades')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => [
                'code' => $row->code,
                'min_weight_g' => $row->min_weight_g === null ? null : (int) $row->min_weight_g,
                'max_weight_g' => $row->max_weight_g === null ? null : (int) $row->max_weight_g,
                'sort_order' => (int) $row->sort_order,
                'is_active' => (int) $row->is_active,
            ])
            ->all();

        $this->assertSame([
            ['code' => 'UNDER_200G', 'min_weight_g' => 1, 'max_weight_g' => 199, 'sort_order' => 1, 'is_active' => 1],
            ['code' => 'G200_299', 'min_weight_g' => 200, 'max_weight_g' => 299, 'sort_order' => 2, 'is_active' => 1],
            ['code' => 'G300_399', 'min_weight_g' => 300, 'max_weight_g' => 399, 'sort_order' => 3, 'is_active' => 1],
            ['code' => 'G400_499', 'min_weight_g' => 400, 'max_weight_g' => 499, 'sort_order' => 4, 'is_active' => 1],
            ['code' => 'G500_699', 'min_weight_g' => 500, 'max_weight_g' => 699, 'sort_order' => 5, 'is_active' => 1],
            ['code' => 'G700_999', 'min_weight_g' => 700, 'max_weight_g' => 999, 'sort_order' => 6, 'is_active' => 1],
            ['code' => 'G1000_1999', 'min_weight_g' => 1000, 'max_weight_g' => 1999, 'sort_order' => 7, 'is_active' => 1],
            ['code' => 'G2000_UP', 'min_weight_g' => 2000, 'max_weight_g' => null, 'sort_order' => 8, 'is_active' => 1],
        ], $sizeGrades);
    }
}
