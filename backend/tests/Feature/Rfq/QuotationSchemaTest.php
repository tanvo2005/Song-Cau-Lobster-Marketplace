<?php

declare(strict_types=1);

namespace Tests\Feature\Rfq;

use App\Enums\FarmVerificationStatus;
use App\Enums\QuotationStatus;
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

final class QuotationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_quotations_columns_types_defaults_generated_column_and_indexes_match_schema(): void
    {
        $this->assertTrue(Schema::hasTable('quotations'));
        $this->assertTrue(Schema::hasColumns('quotations', [
            'id',
            'rfq_id',
            'version_no',
            'proposed_by',
            'proposer_side',
            'unit_price',
            'quantity_kg',
            'delivery_terms',
            'payment_terms',
            'delivery_date',
            'note',
            'valid_until',
            'status',
            'accepted_rfq_id',
            'responded_by',
            'responded_at',
            'reject_reason',
            'created_at',
        ]));
        $this->assertFalse(Schema::hasColumn('quotations', 'updated_at'));

        /** @var list<object{COLUMN_NAME: string, DATA_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null, CHARACTER_MAXIMUM_LENGTH: int|string|null, NUMERIC_PRECISION: int|string|null, NUMERIC_SCALE: int|string|null, EXTRA: string, GENERATION_EXPRESSION: string|null}> $columns */
        $columns = DB::select(
            'SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE, EXTRA, GENERATION_EXPRESSION
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'quotations']
        );

        $colMap = [];
        foreach ($columns as $col) {
            $colMap[$col->COLUMN_NAME] = $col;
        }

        $this->assertCount(18, $colMap);
        $this->assertSame('smallint', strtolower($colMap['version_no']->DATA_TYPE));
        $this->assertSame('NO', strtoupper($colMap['version_no']->IS_NULLABLE));

        $this->assertSame('varchar', strtolower($colMap['proposer_side']->DATA_TYPE));
        $this->assertSame(10, (int) $colMap['proposer_side']->CHARACTER_MAXIMUM_LENGTH);

        $this->assertSame('decimal', strtolower($colMap['unit_price']->DATA_TYPE));
        $this->assertSame(15, (int) $colMap['unit_price']->NUMERIC_PRECISION);
        $this->assertSame(0, (int) $colMap['unit_price']->NUMERIC_SCALE);
        $this->assertSame('NO', strtoupper($colMap['unit_price']->IS_NULLABLE));

        $this->assertSame('decimal', strtolower($colMap['quantity_kg']->DATA_TYPE));
        $this->assertSame(12, (int) $colMap['quantity_kg']->NUMERIC_PRECISION);
        $this->assertSame(3, (int) $colMap['quantity_kg']->NUMERIC_SCALE);
        $this->assertSame('NO', strtoupper($colMap['quantity_kg']->IS_NULLABLE));

        $this->assertSame(500, (int) $colMap['delivery_terms']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('YES', strtoupper($colMap['delivery_terms']->IS_NULLABLE));
        $this->assertSame(500, (int) $colMap['payment_terms']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('YES', strtoupper($colMap['payment_terms']->IS_NULLABLE));
        $this->assertSame('date', strtolower($colMap['delivery_date']->DATA_TYPE));
        $this->assertSame(1000, (int) $colMap['note']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('datetime', strtolower($colMap['valid_until']->DATA_TYPE));

        $this->assertSame('varchar', strtolower($colMap['status']->DATA_TYPE));
        $this->assertSame(15, (int) $colMap['status']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('sent', $colMap['status']->COLUMN_DEFAULT);

        // Cột sinh accepted_rfq_id khớp QuotationStatus::Accepted (ADR-0006, Q-S4-10)
        $this->assertSame('bigint', strtolower($colMap['accepted_rfq_id']->DATA_TYPE));
        $this->assertSame('YES', strtoupper($colMap['accepted_rfq_id']->IS_NULLABLE));
        $this->assertStringContainsString('STORED GENERATED', strtoupper($colMap['accepted_rfq_id']->EXTRA));
        $normalizedExpr = str_replace("\\'", "'", (string) ($colMap['accepted_rfq_id']->GENERATION_EXPRESSION ?? ''));
        $this->assertStringContainsString("'".QuotationStatus::Accepted->value."'", $normalizedExpr);

        /** @var list<object{INDEX_NAME: string, COLUMN_NAME: string, NON_UNIQUE: int|string, SEQ_IN_INDEX: int|string}> $indexes */
        $indexes = DB::select(
            'SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE, SEQ_IN_INDEX
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
             ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [DB::getDatabaseName(), 'quotations']
        );

        $indexCols = [];
        $indexNonUnique = [];
        foreach ($indexes as $index) {
            $indexCols[$index->INDEX_NAME][] = $index->COLUMN_NAME;
            $indexNonUnique[$index->INDEX_NAME] = (int) $index->NON_UNIQUE;
        }

        $this->assertSame(['rfq_id', 'version_no'], $indexCols['uq_quote_version'] ?? []);
        $this->assertSame(0, $indexNonUnique['uq_quote_version'] ?? null);
        $this->assertSame(['accepted_rfq_id'], $indexCols['uq_quote_one_accepted'] ?? []);
        $this->assertSame(0, $indexNonUnique['uq_quote_one_accepted'] ?? null);
        $this->assertSame(['rfq_id', 'status'], $indexCols['idx_quote_status'] ?? []);
    }

    public function test_quotations_foreign_keys_exist_and_match_referenced_tables(): void
    {
        $this->assertTrue(Schema::hasTable('quotations'));

        /** @var list<object{CONSTRAINT_NAME: string, COLUMN_NAME: string, REFERENCED_TABLE_NAME: string, REFERENCED_COLUMN_NAME: string}> $fks */
        $fks = DB::select(
            'SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [DB::getDatabaseName(), 'quotations']
        );

        $fkMap = [];
        foreach ($fks as $fk) {
            $fkMap[$fk->CONSTRAINT_NAME] = [
                'column' => $fk->COLUMN_NAME,
                'table' => $fk->REFERENCED_TABLE_NAME,
                'ref_column' => $fk->REFERENCED_COLUMN_NAME,
            ];
        }

        $this->assertSame(['column' => 'rfq_id', 'table' => 'rfqs', 'ref_column' => 'id'], $fkMap['fk_quote_rfq'] ?? null);
        $this->assertSame(['column' => 'proposed_by', 'table' => 'users', 'ref_column' => 'id'], $fkMap['fk_quote_proposer'] ?? null);
        $this->assertSame(['column' => 'responded_by', 'table' => 'users', 'ref_column' => 'id'], $fkMap['fk_quote_responder'] ?? null);
    }

    public function test_unique_version_constraint_rejects_duplicate_version_no_within_same_rfq(): void
    {
        $ctx = $this->createFixture();

        $this->insertRawQuotation($ctx['rfq1Id'], 1, $ctx['farmer']->id, 'seller', 'sent');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('uq_quote_version');

        $this->insertRawQuotation($ctx['rfq1Id'], 1, $ctx['trader']->id, 'buyer', 'sent');
    }

    public function test_generated_accepted_rfq_id_rejects_second_accepted_quotation_by_insert_and_by_update(): void
    {
        $ctx = $this->createFixture();

        // Nhiều bản không phải accepted trong cùng 1 RFQ đều cho accepted_rfq_id = NULL
        $v1Id = $this->insertRawQuotation($ctx['rfq1Id'], 1, $ctx['farmer']->id, 'seller', 'countered');
        $v2Id = $this->insertRawQuotation($ctx['rfq1Id'], 2, $ctx['trader']->id, 'buyer', 'rejected');
        $v3Id = $this->insertRawQuotation($ctx['rfq1Id'], 3, $ctx['farmer']->id, 'seller', 'accepted');
        $v4Id = $this->insertRawQuotation($ctx['rfq1Id'], 4, $ctx['trader']->id, 'buyer', 'sent');

        $this->assertNull(DB::table('quotations')->where('id', $v1Id)->value('accepted_rfq_id'));
        $this->assertNull(DB::table('quotations')->where('id', $v2Id)->value('accepted_rfq_id'));
        $this->assertSame($ctx['rfq1Id'], (int) DB::table('quotations')->where('id', $v3Id)->value('accepted_rfq_id'));
        $this->assertNull(DB::table('quotations')->where('id', $v4Id)->value('accepted_rfq_id'));

        // RFQ khác vẫn được có báo giá accepted bình thường
        $rfq2AcceptedId = $this->insertRawQuotation($ctx['rfq2Id'], 1, $ctx['farmer']->id, 'seller', 'accepted');
        $this->assertSame($ctx['rfq2Id'], (int) DB::table('quotations')->where('id', $rfq2AcceptedId)->value('accepted_rfq_id'));

        // Cố tình UPDATE bản v4 cùng rfq1 sang accepted phải bị DB từ chối
        try {
            DB::table('quotations')->where('id', $v4Id)->update(['status' => 'accepted']);
            $this->fail('Expected uq_quote_one_accepted violation on UPDATE.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('uq_quote_one_accepted', $e->getMessage());
        }

        // Cố tình INSERT thêm bản v5 trạng thái accepted cho cùng rfq1 phải bị DB từ chối
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('uq_quote_one_accepted');

        $this->insertRawQuotation($ctx['rfq1Id'], 5, $ctx['farmer']->id, 'seller', 'accepted');
    }

    public function test_check_constraint_rejects_invalid_proposer_side(): void
    {
        $this->assertTrue(Schema::hasTable('quotations'));
        $ctx = $this->createFixture();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_quote_side');
        $this->insertRawQuotation($ctx['rfq1Id'], 1, $ctx['farmer']->id, 'admin', 'sent');
    }

    public function test_check_constraint_rejects_invalid_status(): void
    {
        $this->assertTrue(Schema::hasTable('quotations'));
        $ctx = $this->createFixture();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_quote_status');
        $this->insertRawQuotation($ctx['rfq1Id'], 1, $ctx['farmer']->id, 'seller', 'draft');
    }

    /**
     * @return array<string, array{0: int, 1: string}>
     */
    public static function invalidValsProvider(): array
    {
        return [
            'zero unit price' => [0, '10.000'],
            'negative unit price' => [-50000, '10.000'],
            'zero quantity' => [1400000, '0.000'],
            'negative quantity' => [1400000, '-2.500'],
        ];
    }

    #[DataProvider('invalidValsProvider')]
    public function test_check_constraint_rejects_non_positive_unit_price_or_quantity(int $price, string $qty): void
    {
        $this->assertTrue(Schema::hasTable('quotations'));
        $ctx = $this->createFixture();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_quote_vals');
        $this->insertRawQuotation($ctx['rfq1Id'], 1, $ctx['farmer']->id, 'seller', 'sent', $price, $qty);
    }

    public function test_foreign_key_rejects_non_existent_rfq(): void
    {
        $ctx = $this->createFixture();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_quote_rfq');

        $this->insertRawQuotation(9999999, 1, $ctx['farmer']->id, 'seller', 'sent');
    }

    private function insertRawQuotation(
        int $rfqId,
        int $versionNo,
        int $proposedBy,
        string $side,
        string $status,
        int $unitPrice = 1400000,
        string $qty = '25.500',
    ): int {
        $now = now();

        return DB::table('quotations')->insertGetId([
            'rfq_id' => $rfqId,
            'version_no' => $versionNo,
            'proposed_by' => $proposedBy,
            'proposer_side' => $side,
            'unit_price' => $unitPrice,
            'quantity_kg' => $qty,
            'delivery_terms' => 'Giao tại bến Xuân Đài',
            'payment_terms' => 'Chuyển khoản ngoại tuyến khi nhận hàng',
            'delivery_date' => $now->copy()->addDays(2)->format('Y-m-d'),
            'note' => 'Báo giá phiên bản '.$versionNo,
            'valid_until' => $now->copy()->addDays(3),
            'status' => $status,
            'created_at' => $now,
        ]);
    }

    /**
     * @return array{farmer: User, trader: User, rfq1Id: int, rfq2Id: int}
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
            'full_name' => 'Hộ nuôi Quote Schema',
            'email' => 'quote-schema-farmer@example.test',
            'phone' => '0905510001',
            'password' => 'Password123!',
        ]);
        $farmer->role_id = $farmerRole->id;
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $trader = new User([
            'full_name' => 'Thương lái Quote Schema',
            'email' => 'quote-schema-trader@example.test',
            'phone' => '0905510002',
            'password' => 'Password123!',
        ]);
        $trader->role_id = $traderRole->id;
        $trader->status = UserStatus::Active;
        $trader->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Xuân Đài Quote',
            'representative_name' => 'Nguyễn Văn Quote',
            'phone' => '0905510001',
            'address' => 'Phường Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->save();

        $listing1 = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm xanh loại 1 - Lô A',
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
            'title' => 'Tôm hùm xanh loại 1 - Lô B',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing2->farm_id = $farm->id;
        $listing2->area_id = $area->id;
        $listing2->status = SupplyListingStatus::Open;
        $listing2->published_at = now();
        $listing2->save();

        $now = now();
        $rfq1Id = DB::table('rfqs')->insertGetId([
            'code' => 'RFQ-20261217-QSCH01',
            'listing_id' => $listing1->id,
            'buyer_id' => $trader->id,
            'seller_farm_id' => $farm->id,
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'requested_quantity_kg' => '30.000',
            'status' => RfqStatus::Sent->value,
            'sent_at' => $now,
            'expires_at' => $now->copy()->addDays(7),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $rfq2Id = DB::table('rfqs')->insertGetId([
            'code' => 'RFQ-20261217-QSCH02',
            'listing_id' => $listing2->id,
            'buyer_id' => $trader->id,
            'seller_farm_id' => $farm->id,
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'requested_quantity_kg' => '40.000',
            'status' => RfqStatus::Sent->value,
            'sent_at' => $now,
            'expires_at' => $now->copy()->addDays(7),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [
            'farmer' => $farmer,
            'trader' => $trader,
            'rfq1Id' => $rfq1Id,
            'rfq2Id' => $rfq2Id,
        ];
    }
}
