<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_areas_returns_active_areas_ordered_by_sort_order_asc_then_id_asc_without_is_active(): void
    {
        $this->seed(CatalogSeeder::class);

        DB::table('areas')->insert([
            [
                'code' => 'INACTIVE_AREA',
                'name' => 'A Khu vực ẩn',
                'level' => 'ward',
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 0,
                'is_active' => 0,
            ],
            [
                'code' => 'TIE_FIRST_ZETA',
                'name' => 'Zeta Khu vực',
                'level' => 'ward',
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 10,
                'is_active' => 1,
            ],
            [
                'code' => 'TIE_SECOND_ALPHA',
                'name' => 'Alpha Khu vực',
                'level' => 'ward',
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 10,
                'is_active' => 1,
            ],
        ]);

        $response = $this->getJson('/api/v1/areas');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'parent_id',
                        'code',
                        'name',
                        'level',
                        'latitude',
                        'longitude',
                        'sort_order',
                    ],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 7)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonMissingPath('data.0.is_active');

        $items = $response->json('data');

        // Thứ tự phải theo sort_order ASC, id ASC (Phường Xuân Đài trước Phường Sông Cầu; Zeta trước Alpha khi cùng sort_order=10)
        $this->assertSame([
            'PHUONG_XUAN_DAI',
            'PHUONG_SONG_CAU',
            'XA_XUAN_THO',
            'XA_XUAN_CANH',
            'XA_XUAN_LOC',
            'TIE_FIRST_ZETA',
            'TIE_SECOND_ALPHA',
        ], array_column($items, 'code'));

        $this->assertSame([1, 2, 3, 4, 5, 10, 10], array_column($items, 'sort_order'));
        $this->assertNull($items[0]['latitude']);
        $this->assertNull($items[0]['longitude']);
    }

    public function test_get_areas_supports_level_parent_id_and_pagination_filters(): void
    {
        $this->seed(CatalogSeeder::class);

        $songCauId = (int) DB::table('areas')
            ->where('code', 'PHUONG_SONG_CAU')
            ->value('id');

        DB::table('areas')->insert([
            'code' => 'TEST_ZONE_CHILD',
            'name' => 'Khu nuôi thử nghiệm',
            'level' => 'zone',
            'parent_id' => $songCauId,
            'latitude' => null,
            'longitude' => null,
            'sort_order' => 1,
            'is_active' => 1,
        ]);

        $this->getJson('/api/v1/areas?level=zone')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'TEST_ZONE_CHILD')
            ->assertJsonPath('data.0.parent_id', $songCauId)
            ->assertJsonPath('data.0.sort_order', 1);

        $this->getJson('/api/v1/areas?parent_id='.$songCauId)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'TEST_ZONE_CHILD');

        $pageTwo = $this->getJson('/api/v1/areas?level=ward&per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5);

        $this->assertSame(
            ['XA_XUAN_THO', 'XA_XUAN_CANH'],
            array_column($pageTwo->json('data'), 'code')
        );
    }

    #[DataProvider('invalidAreaQueryProvider')]
    public function test_get_areas_rejects_invalid_query_parameters_with_json_422_without_accept_header(
        string $query,
        string $errorField,
    ): void {
        $this->get('/api/v1/areas?'.$query)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$errorField]]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidAreaQueryProvider(): array
    {
        return [
            'invalid level' => ['level=province', 'level'],
            'non-positive parent_id' => ['parent_id=0', 'parent_id'],
            'non-integer parent_id' => ['parent_id=abc', 'parent_id'],
            'per_page below min' => ['per_page=0', 'per_page'],
            'per_page above max' => ['per_page=101', 'per_page'],
            'page below min' => ['page=0', 'page'],
        ];
    }

    public function test_get_lobster_species_returns_active_species_ordered_by_sort_order_without_is_active(): void
    {
        $this->seed(CatalogSeeder::class);

        DB::table('lobster_species')->insert([
            'code' => 'INACTIVE_SPECIES',
            'name' => 'Loài ẩn',
            'scientific_name' => null,
            'description' => null,
            'sort_order' => 0,
            'is_active' => 0,
        ]);

        $response = $this->getJson('/api/v1/lobster-species');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'code',
                        'name',
                        'scientific_name',
                        'description',
                        'sort_order',
                    ],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonMissingPath('data.0.is_active');

        $this->assertSame(
            ['TOM_HUM_BONG', 'TOM_HUM_XANH'],
            array_column($response->json('data'), 'code')
        );
    }

    public function test_get_lobster_species_rejects_invalid_pagination_parameters(): void
    {
        $this->get('/api/v1/lobster-species?per_page=101')
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['per_page']]);
    }

    public function test_get_size_grades_returns_active_option_b_grades_ordered_by_sort_order_without_is_active(): void
    {
        $this->seed(CatalogSeeder::class);

        DB::table('size_grades')->insert([
            'code' => 'INACTIVE_SIZE',
            'name' => 'Hạng ẩn',
            'min_weight_g' => 1,
            'max_weight_g' => 10,
            'sort_order' => 0,
            'is_active' => 0,
        ]);

        $response = $this->getJson('/api/v1/size-grades');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'code',
                        'name',
                        'min_weight_g',
                        'max_weight_g',
                        'sort_order',
                    ],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 8)
            ->assertJsonMissingPath('data.0.is_active');

        $items = $response->json('data');

        $this->assertSame([
            'UNDER_200G',
            'G200_299',
            'G300_399',
            'G400_499',
            'G500_699',
            'G700_999',
            'G1000_1999',
            'G2000_UP',
        ], array_column($items, 'code'));

        $this->assertNull($items[7]['max_weight_g']);
        $this->assertSame(2000, $items[7]['min_weight_g']);
    }

    public function test_get_size_grades_rejects_invalid_pagination_parameters(): void
    {
        $this->get('/api/v1/size-grades?per_page=0')
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['per_page']]);
    }
}
