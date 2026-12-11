<?php

declare(strict_types=1);

namespace Tests\Feature\Supply;

use App\Enums\FarmVerificationStatus;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Farm;
use App\Models\ListingReview;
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
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ListingReviewSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_listing_reviews_columns_types_defaults_and_index_match_schema(): void
    {
        $this->assertTrue(Schema::hasTable('listing_reviews'));
        $this->assertTrue(Schema::hasColumns('listing_reviews', [
            'id',
            'listing_id',
            'admin_id',
            'action',
            'reason',
            'created_at',
        ]));
        $this->assertFalse(Schema::hasColumn('listing_reviews', 'updated_at'));

        /** @var list<object{COLUMN_NAME: string, DATA_TYPE: string, IS_NULLABLE: string, CHARACTER_MAXIMUM_LENGTH: int|string|null}> $columns */
        $columns = DB::select(
            'SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, CHARACTER_MAXIMUM_LENGTH
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'listing_reviews']
        );

        $columnMap = [];
        foreach ($columns as $column) {
            $columnMap[$column->COLUMN_NAME] = $column;
        }

        $this->assertSame('bigint', strtolower($columnMap['listing_id']->DATA_TYPE));
        $this->assertSame('NO', strtoupper($columnMap['listing_id']->IS_NULLABLE));

        $this->assertSame('bigint', strtolower($columnMap['admin_id']->DATA_TYPE));
        $this->assertSame('NO', strtoupper($columnMap['admin_id']->IS_NULLABLE));

        $this->assertSame('varchar', strtolower($columnMap['action']->DATA_TYPE));
        $this->assertSame(15, (int) $columnMap['action']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('NO', strtoupper($columnMap['action']->IS_NULLABLE));

        $this->assertSame('varchar', strtolower($columnMap['reason']->DATA_TYPE));
        $this->assertSame(500, (int) $columnMap['reason']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('YES', strtoupper($columnMap['reason']->IS_NULLABLE));

        $this->assertSame('timestamp', strtolower($columnMap['created_at']->DATA_TYPE));
        $this->assertSame('YES', strtoupper($columnMap['created_at']->IS_NULLABLE));

        /** @var list<object{INDEX_NAME: string, COLUMN_NAME: string, SEQ_IN_INDEX: int|string}> $indexes */
        $indexes = DB::select(
            'SELECT INDEX_NAME, COLUMN_NAME, SEQ_IN_INDEX
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
             ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [DB::getDatabaseName(), 'listing_reviews']
        );

        $indexCols = [];
        foreach ($indexes as $index) {
            $indexCols[$index->INDEX_NAME][] = $index->COLUMN_NAME;
        }

        $this->assertSame(['listing_id', 'created_at'], $indexCols['idx_lrev_listing'] ?? []);
    }

    #[DataProvider('foreignKeyProvider')]
    public function test_listing_reviews_enforces_foreign_keys(
        string $column,
        string $expectedConstraint,
    ): void {
        $this->assertTrue(Schema::hasTable('listing_reviews'));

        [$listingId, $adminId] = $this->createListingAndAdmin();

        $row = [
            'listing_id' => $listingId,
            'admin_id' => $adminId,
            'action' => 'approve',
            'reason' => null,
            'created_at' => now(),
        ];
        $row[$column] = 999999999;

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage($expectedConstraint);

        DB::table('listing_reviews')->insert($row);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function foreignKeyProvider(): array
    {
        return [
            'listing_id' => ['listing_id', 'fk_lrev_listing'],
            'admin_id' => ['admin_id', 'fk_lrev_admin'],
        ];
    }

    public function test_listing_reviews_check_constraint_rejects_invalid_action(): void
    {
        $this->assertTrue(Schema::hasTable('listing_reviews'));

        [$listingId, $adminId] = $this->createListingAndAdmin();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_lrev_action');

        DB::table('listing_reviews')->insert([
            'listing_id' => $listingId,
            'admin_id' => $adminId,
            'action' => 'delete',
            'reason' => 'Invalid action',
            'created_at' => now(),
        ]);
    }

    public function test_listing_review_model_accepts_valid_actions_and_enforces_immutability(): void
    {
        $this->assertTrue(Schema::hasTable('listing_reviews'));
        $this->assertTrue(class_exists(ListingReview::class));

        [$listingId, $adminId] = $this->createListingAndAdmin();

        foreach (['approve', 'reject', 'hide', 'unhide'] as $action) {
            DB::table('listing_reviews')->insert([
                'listing_id' => $listingId,
                'admin_id' => $adminId,
                'action' => $action,
                'reason' => 'Reason for '.$action,
                'created_at' => now(),
            ]);
        }

        $this->assertSame(4, DB::table('listing_reviews')->where('listing_id', $listingId)->count());

        $review = ListingReview::query()->where('listing_id', $listingId)->firstOrFail();
        $originalReason = $review->reason;

        try {
            $review->update(['reason' => 'Tampered reason']);
            $this->fail('Expected LogicException when updating immutable ListingReview.');
        } catch (LogicException) {
            // Expected
        }

        try {
            $review->delete();
            $this->fail('Expected LogicException when deleting immutable ListingReview.');
        } catch (LogicException) {
            // Expected
        }

        $this->assertSame(
            $originalReason,
            DB::table('listing_reviews')->where('id', $review->id)->value('reason')
        );
        $this->assertSame(4, DB::table('listing_reviews')->where('listing_id', $listingId)->count());
    }

    public function test_supply_listing_reviews_relation_orders_newest_first(): void
    {
        $this->assertTrue(Schema::hasTable('listing_reviews'));
        $this->assertTrue(method_exists(SupplyListing::class, 'reviews'));

        [$listingId, $adminId] = $this->createListingAndAdmin();
        $sameTimestamp = now()->subMinutes(10);

        $oldest = (int) DB::table('listing_reviews')->insertGetId([
            'listing_id' => $listingId,
            'admin_id' => $adminId,
            'action' => 'reject',
            'reason' => 'Lần 1',
            'created_at' => now()->subHour(),
        ]);
        $tieEarlier = (int) DB::table('listing_reviews')->insertGetId([
            'listing_id' => $listingId,
            'admin_id' => $adminId,
            'action' => 'approve',
            'reason' => 'Lần 2',
            'created_at' => $sameTimestamp,
        ]);
        $tieLater = (int) DB::table('listing_reviews')->insertGetId([
            'listing_id' => $listingId,
            'admin_id' => $adminId,
            'action' => 'hide',
            'reason' => 'Lần 3',
            'created_at' => $sameTimestamp,
        ]);

        $listing = SupplyListing::query()->with('reviews')->findOrFail($listingId);
        $orderedIds = $listing->reviews->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        $this->assertSame([$tieLater, $tieEarlier, $oldest], $orderedIds);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function createListingAndAdmin(): array
    {
        $this->seed(CatalogSeeder::class);

        $areaId = (int) Area::query()->where('code', 'PHUONG_XUAN_DAI')->value('id');
        $speciesId = (int) LobsterSpecies::query()->where('code', 'TOM_HUM_XANH')->value('id');
        $sizeId = (int) SizeGrade::query()->where('code', 'G300_399')->value('id');

        $farmer = new User([
            'full_name' => 'Review Schema Farmer',
            'email' => 'lrev-farmer-'.uniqid().'@example.test',
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $farmer->role_id = (int) Role::query()->where('code', RoleCode::Farmer->value)->value('id');
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $admin = new User([
            'full_name' => 'Review Schema Admin',
            'email' => 'lrev-admin-'.uniqid().'@example.test',
            'phone' => '0905999888',
            'password' => 'Seafood123',
        ]);
        $admin->role_id = (int) Role::query()->where('code', RoleCode::Admin->value)->value('id');
        $admin->status = UserStatus::Active;
        $admin->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Review Schema',
            'representative_name' => 'Nguyễn Văn C',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Unsubmitted;
        $farm->verified_at = null;
        $farm->save();

        $listingId = (int) DB::table('supply_listings')->insertGetId([
            'farm_id' => $farm->id,
            'raft_id' => null,
            'species_id' => $speciesId,
            'size_grade_id' => $sizeId,
            'area_id' => $areaId,
            'title' => 'Tôm hùm xanh kiểm thử review',
            'description' => 'Mô tả mẫu',
            'reference_price' => '1200000',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
            'expected_harvest_date' => '2026-12-20',
            'status' => 'pending_review',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$listingId, $admin->id];
    }
}
