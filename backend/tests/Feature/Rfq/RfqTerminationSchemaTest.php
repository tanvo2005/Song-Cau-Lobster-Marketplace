<?php

declare(strict_types=1);

namespace Tests\Feature\Rfq;

use App\Enums\FarmVerificationStatus;
use App\Enums\QuotationSide;
use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleCode;
use App\Enums\SupplyListingStatus;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Farm;
use App\Models\LobsterSpecies;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class RfqTerminationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_rfqs_and_quotations_have_termination_columns_and_closer_foreign_key(): void
    {
        $dbName = DB::connection()->getDatabaseName();

        $rfqColumns = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $dbName)
            ->where('TABLE_NAME', 'rfqs')
            ->whereIn('COLUMN_NAME', ['closed_by', 'close_reason', 'closed_at'])
            ->get()
            ->keyBy('COLUMN_NAME');

        $this->assertTrue($rfqColumns->has('closed_by'));
        $this->assertSame('bigint unsigned', strtolower((string) $rfqColumns['closed_by']->COLUMN_TYPE));
        $this->assertSame('YES', $rfqColumns['closed_by']->IS_NULLABLE);

        $this->assertTrue($rfqColumns->has('close_reason'));
        $this->assertSame('varchar(500)', strtolower((string) $rfqColumns['close_reason']->COLUMN_TYPE));
        $this->assertSame('YES', $rfqColumns['close_reason']->IS_NULLABLE);

        $this->assertTrue($rfqColumns->has('closed_at'));
        $this->assertSame('datetime', strtolower((string) $rfqColumns['closed_at']->DATA_TYPE));
        $this->assertSame('YES', $rfqColumns['closed_at']->IS_NULLABLE);

        $closerFk = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $dbName)
            ->where('TABLE_NAME', 'rfqs')
            ->where('CONSTRAINT_NAME', 'fk_rfq_closer')
            ->first();

        $this->assertNotNull($closerFk);
        $this->assertSame('closed_by', $closerFk->COLUMN_NAME);
        $this->assertSame('users', $closerFk->REFERENCED_TABLE_NAME);
        $this->assertSame('id', $closerFk->REFERENCED_COLUMN_NAME);

        $quotationRejectReason = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $dbName)
            ->where('TABLE_NAME', 'quotations')
            ->where('COLUMN_NAME', 'reject_reason')
            ->first();

        $this->assertNotNull($quotationRejectReason);
        $this->assertSame('varchar(500)', strtolower((string) $quotationRejectReason->COLUMN_TYPE));
        $this->assertSame('YES', $quotationRejectReason->IS_NULLABLE);
    }

    public function test_rfq_closer_foreign_key_rejects_unknown_user_and_models_guard_mass_assignment(): void
    {
        $ctx = $this->createFixture();

        $rfq = new Rfq([
            'listing_id' => $ctx['listing']->id,
            'size_grade_id' => $ctx['listing']->size_grade_id,
            'requested_quantity_kg' => '25.000',
            'closed_by' => $ctx['trader']->id,
            'close_reason' => 'Không được mass assign',
            'closed_at' => now(),
        ]);

        $this->assertNull($rfq->closed_by);
        $this->assertNull($rfq->close_reason);
        $this->assertNull($rfq->closed_at);

        $rfq->code = 'RFQ-20261219-SCH001';
        $rfq->buyer_id = $ctx['trader']->id;
        $rfq->seller_farm_id = $ctx['farm']->id;
        $rfq->species_id = $ctx['listing']->species_id;
        $rfq->status = RfqStatus::Sent;
        $rfq->sent_at = now();
        $rfq->expires_at = now()->addDays(7);
        $rfq->save();

        try {
            DB::table('rfqs')->where('id', $rfq->id)->update(['closed_by' => 999999999]);
            $this->fail('Expected foreign key constraint fk_rfq_closer to fail.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) ($e->errorInfo[0] ?? ''));
        }

        // Quotation model: reject_reason không được mass-assign, chỉ ghi được đúng 1 lần khi sent -> rejected
        $quotation = new Quotation([
            'unit_price' => 1450000,
            'quantity_kg' => '25.000',
            'reject_reason' => 'Không được mass assign',
        ]);
        $this->assertNull($quotation->reject_reason);

        $quotation->rfq_id = $rfq->id;
        $quotation->version_no = 1;
        $quotation->proposed_by = $ctx['farmer']->id;
        $quotation->proposer_side = QuotationSide::Seller;
        $quotation->valid_until = now()->addDays(3);
        $quotation->status = QuotationStatus::Sent;
        $quotation->created_at = now();
        $quotation->save();

        $quotation->status = QuotationStatus::Rejected;
        $quotation->responded_by = $ctx['trader']->id;
        $quotation->responded_at = now();
        $quotation->reject_reason = 'Giá vượt ngân sách thu mua tuần này.';
        $quotation->save();

        $this->assertSame('Giá vượt ngân sách thu mua tuần này.', $quotation->fresh()?->reject_reason);

        // Sau khi terminal không thể sửa lại reject_reason
        $reloaded = Quotation::query()->findOrFail($quotation->id);
        $reloaded->reject_reason = 'Cố sửa lý do sau khi đã kết thúc.';

        $this->expectException(LogicException::class);
        $reloaded->save();
    }

    /**
     * @return array{farmer: User, trader: User, farm: Farm, listing: SupplyListing}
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
            'full_name' => 'Hộ Schema S405a',
            'email' => 's405a-schema-farmer@example.test',
            'phone' => '0905123001',
            'password' => 'Password123!',
        ]);
        $farmer->role_id = $farmerRole->id;
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $trader = new User([
            'full_name' => 'Thương lái Schema S405a',
            'email' => 's405a-schema-trader@example.test',
            'phone' => '0905123002',
            'password' => 'Password123!',
        ]);
        $trader->role_id = $traderRole->id;
        $trader->status = UserStatus::Active;
        $trader->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Schema S405a',
            'representative_name' => 'Nguyễn Văn Sơ Đồ',
            'phone' => '0905123003',
            'address' => 'Xuân Thành, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->save();

        $listing = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm schema S4-05a',
            'reference_price' => 1400000,
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now();
        $listing->save();

        return compact('farmer', 'trader', 'farm', 'listing');
    }
}
