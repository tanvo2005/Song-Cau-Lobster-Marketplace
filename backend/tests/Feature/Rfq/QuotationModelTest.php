<?php

declare(strict_types=1);

namespace Tests\Feature\Rfq;

use App\Enums\AuditEntityType;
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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class QuotationModelTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);

        parent::tearDown();
    }

    public function test_enums_and_rfq_config_provide_expected_values(): void
    {
        $this->assertSame(
            ['sent', 'countered', 'accepted', 'rejected', 'expired', 'withdrawn'],
            QuotationStatus::values()
        );
        $this->assertFalse(QuotationStatus::Sent->isTerminal());
        $this->assertTrue(QuotationStatus::Countered->isTerminal());
        $this->assertTrue(QuotationStatus::Accepted->isTerminal());
        $this->assertTrue(QuotationStatus::Rejected->isTerminal());
        $this->assertTrue(QuotationStatus::Expired->isTerminal());
        $this->assertTrue(QuotationStatus::Withdrawn->isTerminal());

        $this->assertSame(['seller', 'buyer'], QuotationSide::values());
        $this->assertSame(QuotationSide::Buyer, QuotationSide::Seller->opposite());
        $this->assertSame(QuotationSide::Seller, QuotationSide::Buyer->opposite());
        $this->assertSame('quotation', AuditEntityType::Quotation->value);

        $this->assertSame(3, (int) config('rfq.quotation_validity_days'));
        $this->assertSame(30, (int) config('rfq.negotiate_rate_limit_max_attempts'));
        $this->assertSame(10, (int) config('rfq.negotiate_rate_limit_decay_minutes'));
        $this->assertSame(60, (int) config('rfq.action_rate_limit_max_attempts'));
        $this->assertSame(10, (int) config('rfq.action_rate_limit_decay_minutes'));
        $this->assertSame(10, (int) config('rfq.max_quotation_versions'));
    }

    public function test_quotation_casts_decimals_strictly_and_blocks_mass_assignment_of_system_fields(): void
    {
        $ctx = $this->createFixture();

        $quotation = new Quotation([
            'unit_price' => 1425000,
            'quantity_kg' => '32.125',
            'delivery_terms' => 'Giao tại bến Xuân Đài',
            'payment_terms' => 'Thanh toán chuyển khoản khi cân thực tế',
            'delivery_date' => '2026-12-22',
            'note' => 'Tôm khỏe, đóng oxy',
            // Các trường hệ thống/vòng đời không được phép mass-assign
            'rfq_id' => 999999,
            'version_no' => 99,
            'proposed_by' => 999999,
            'proposer_side' => 'buyer',
            'status' => 'accepted',
            'responded_by' => 999999,
        ]);

        $this->assertNull($quotation->getAttribute('rfq_id'));
        $this->assertNull($quotation->getAttribute('version_no'));
        $this->assertNull($quotation->getAttribute('proposed_by'));
        $this->assertNull($quotation->getAttribute('proposer_side'));
        $this->assertNull($quotation->getAttribute('status'));
        $this->assertNull($quotation->getAttribute('responded_by'));

        $quotation->rfq_id = $ctx['rfq']->id;
        $quotation->version_no = 1;
        $quotation->proposed_by = $ctx['farmer']->id;
        $quotation->proposer_side = QuotationSide::Seller;
        $quotation->valid_until = now()->addDays(3);
        $quotation->status = QuotationStatus::Sent;
        $quotation->save();

        $fresh = Quotation::query()->findOrFail($quotation->id);
        $this->assertSame(1425000, $fresh->unit_price);
        $this->assertSame('32.125', $fresh->quantity_kg);
        $this->assertSame(QuotationSide::Seller, $fresh->proposer_side);
        $this->assertSame(QuotationStatus::Sent, $fresh->status);
    }

    /**
     * @return array<string, array{0: QuotationStatus}>
     */
    public static function terminalStatusesProvider(): array
    {
        return [
            'countered' => [QuotationStatus::Countered],
            'accepted' => [QuotationStatus::Accepted],
            'rejected' => [QuotationStatus::Rejected],
            'expired' => [QuotationStatus::Expired],
            'withdrawn' => [QuotationStatus::Withdrawn],
        ];
    }

    #[DataProvider('terminalStatusesProvider')]
    public function test_sent_quotation_can_transition_once_to_terminal_status_and_rejects_second_update(QuotationStatus $terminalStatus): void
    {
        $ctx = $this->createFixture();
        $quotation = $this->createQuotation($ctx['rfq'], 1, $ctx['farmer'], QuotationSide::Seller);

        $respondedAt = Carbon::create(2026, 12, 17, 15, 0, 0, (string) config('app.timezone'));
        $quotation->status = $terminalStatus;
        $quotation->responded_by = $terminalStatus === QuotationStatus::Expired ? null : $ctx['trader']->id;
        $quotation->responded_at = $respondedAt;
        $quotation->save();

        $fresh = Quotation::query()->findOrFail($quotation->id);
        $this->assertSame($terminalStatus, $fresh->status);

        // Không được phép đổi trạng thái lần 2 sau khi đã terminal
        $this->expectException(LogicException::class);
        $fresh->status = $terminalStatus === QuotationStatus::Rejected
            ? QuotationStatus::Accepted
            : QuotationStatus::Rejected;
        $fresh->save();
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function immutableFieldEditsProvider(): array
    {
        return [
            'unit_price' => ['unit_price', 1500000],
            'quantity_kg' => ['quantity_kg', '99.000'],
            'delivery_terms' => ['delivery_terms', 'Đổi nơi giao'],
            'payment_terms' => ['payment_terms', 'Đổi điều khoản'],
            'delivery_date' => ['delivery_date', '2026-12-30'],
            'note' => ['note', 'Sửa ghi chú'],
            'valid_until' => ['valid_until', '2026-12-31 12:00:00'],
            'version_no' => ['version_no', 2],
            'proposer_side' => ['proposer_side', QuotationSide::Buyer],
        ];
    }

    #[DataProvider('immutableFieldEditsProvider')]
    public function test_updating_any_commercial_or_identity_field_throws_logic_exception(string $field, mixed $newValue): void
    {
        $ctx = $this->createFixture();
        $quotation = $this->createQuotation($ctx['rfq'], 1, $ctx['farmer'], QuotationSide::Seller);

        $this->expectException(LogicException::class);

        $quotation->setAttribute($field, $newValue);
        $quotation->save();
    }

    public function test_updating_lifecycle_fields_without_leaving_sent_throws_logic_exception(): void
    {
        $ctx = $this->createFixture();
        $quotation = $this->createQuotation($ctx['rfq'], 1, $ctx['farmer'], QuotationSide::Seller);

        $this->expectException(LogicException::class);

        $quotation->responded_by = $ctx['trader']->id;
        $quotation->responded_at = now();
        $quotation->save();
    }

    public function test_deleting_quotation_throws_logic_exception_and_preserves_row(): void
    {
        $ctx = $this->createFixture();
        $quotation = $this->createQuotation($ctx['rfq'], 1, $ctx['farmer'], QuotationSide::Seller);

        try {
            $quotation->delete();
            $this->fail('Expected LogicException when deleting quotation.');
        } catch (LogicException) {
            $this->assertDatabaseHas('quotations', ['id' => $quotation->id]);
        }
    }

    public function test_rfq_quotations_and_latest_quotation_relations_order_and_eager_load_cleanly(): void
    {
        $ctx = $this->createFixture();

        // Chèn theo thứ tự không tuần tự id để chắc chắn sort theo version_no ASC và latestQuotation lấy max version_no
        $v2 = $this->createQuotation($ctx['rfq'], 2, $ctx['trader'], QuotationSide::Buyer, 1380000);
        $v1 = $this->createQuotation($ctx['rfq'], 1, $ctx['farmer'], QuotationSide::Seller, 1450000);
        $v3 = $this->createQuotation($ctx['rfq'], 3, $ctx['farmer'], QuotationSide::Seller, 1410000);

        Model::preventLazyLoading(true);

        $rfq = Rfq::query()
            ->with(['quotations.proposer', 'latestQuotation'])
            ->findOrFail($ctx['rfq']->id);

        $this->assertSame([$v1->id, $v2->id, $v3->id], $rfq->quotations->pluck('id')->all());
        $this->assertSame([1, 2, 3], $rfq->quotations->pluck('version_no')->all());
        $this->assertNotNull($rfq->latestQuotation);
        $this->assertSame($v3->id, $rfq->latestQuotation->id);
        $this->assertSame(3, $rfq->latestQuotation->version_no);
    }

    private function createQuotation(
        Rfq $rfq,
        int $versionNo,
        User $proposer,
        QuotationSide $side,
        int $unitPrice = 1400000,
    ): Quotation {
        $quotation = new Quotation([
            'unit_price' => $unitPrice,
            'quantity_kg' => '25.000',
            'delivery_terms' => 'Giao tại bến Xuân Đài',
            'payment_terms' => 'Chuyển khoản ngoại tuyến',
            'delivery_date' => '2026-12-22',
            'note' => 'Phiên bản '.$versionNo,
        ]);
        $quotation->rfq_id = $rfq->id;
        $quotation->version_no = $versionNo;
        $quotation->proposed_by = $proposer->id;
        $quotation->proposer_side = $side;
        $quotation->valid_until = now()->addDays(3);
        $quotation->status = QuotationStatus::Sent;
        $quotation->save();

        return $quotation;
    }

    /**
     * @return array{farmer: User, trader: User, rfq: Rfq}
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
            'full_name' => 'Hộ nuôi Quote Model',
            'email' => 'quote-model-farmer@example.test',
            'phone' => '0905520001',
            'password' => 'Password123!',
        ]);
        $farmer->role_id = $farmerRole->id;
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $trader = new User([
            'full_name' => 'Thương lái Quote Model',
            'email' => 'quote-model-trader@example.test',
            'phone' => '0905520002',
            'password' => 'Password123!',
        ]);
        $trader->role_id = $traderRole->id;
        $trader->status = UserStatus::Active;
        $trader->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Xuân Đài Model',
            'representative_name' => 'Nguyễn Văn Model',
            'phone' => '0905520001',
            'address' => 'Phường Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->save();

        $listing = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm xanh loại 1 Model',
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now();
        $listing->save();

        $rfq = new Rfq([
            'listing_id' => $listing->id,
            'size_grade_id' => $sizeGrade->id,
            'requested_quantity_kg' => '25.000',
        ]);
        $rfq->code = 'RFQ-20261217-QMOD01';
        $rfq->buyer_id = $trader->id;
        $rfq->seller_farm_id = $farm->id;
        $rfq->species_id = $species->id;
        $rfq->status = RfqStatus::Sent;
        $rfq->sent_at = now();
        $rfq->expires_at = now()->addDays(7);
        $rfq->save();

        return [
            'farmer' => $farmer,
            'trader' => $trader,
            'rfq' => $rfq,
        ];
    }
}
