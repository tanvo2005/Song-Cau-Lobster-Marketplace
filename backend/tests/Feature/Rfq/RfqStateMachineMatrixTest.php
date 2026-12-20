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
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Kiểm thử ma trận máy trạng thái RFQ (S4-06b):
 * Bảo đảm mọi cặp (RfqStatus x Action x Actor) tuân đúng bảng chuyển trạng thái ADR-0006.
 */
final class RfqStateMachineMatrixTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: RfqStatus, 1: string, 2: string, 3: int}>
     */
    public static function stateActionActorMatrixProvider(): array
    {
        $matrix = [];

        // Định nghĩa kết quả mong đợi theo từng trạng thái cho 7 hành động x 2 vai trò
        $expectations = [
            // status => [action => [traderExpected, farmerExpected]]
            RfqStatus::New->value => [
                'submit_v1' => [403, 409],
                'counter' => [409, 409],
                'reject_quotation' => [409, 409],
                'confirm' => [409, 409],
                'reject_rfq' => [403, 409],
                'cancel_rfq' => [409, 403],
                'view_contact' => [409, 409],
            ],
            RfqStatus::Sent->value => [
                'submit_v1' => [403, 201],
                'counter' => [409, 409],
                'reject_quotation' => [409, 409],
                'confirm' => [409, 409],
                'reject_rfq' => [403, 200],
                'cancel_rfq' => [200, 403],
                'view_contact' => [409, 409],
            ],
            RfqStatus::Quoted->value => [
                'submit_v1' => [403, 409],
                'counter' => [201, 409],
                'reject_quotation' => [200, 409],
                'confirm' => [200, 409],
                'reject_rfq' => [403, 409],
                'cancel_rfq' => [200, 403],
                'view_contact' => [409, 409],
            ],
            RfqStatus::Responding->value => [
                'submit_v1' => [403, 409],
                'counter' => [409, 201],
                'reject_quotation' => [409, 200],
                'confirm' => [409, 200],
                'reject_rfq' => [403, 409],
                'cancel_rfq' => [200, 403],
                'view_contact' => [409, 409],
            ],
            RfqStatus::Accepted->value => [
                'submit_v1' => [403, 409],
                'counter' => [409, 409],
                'reject_quotation' => [409, 409],
                'confirm' => [409, 409],
                'reject_rfq' => [403, 409],
                'cancel_rfq' => [409, 403],
                'view_contact' => [200, 200],
            ],
            RfqStatus::Rejected->value => [
                'submit_v1' => [403, 409],
                'counter' => [409, 409],
                'reject_quotation' => [409, 409],
                'confirm' => [409, 409],
                'reject_rfq' => [403, 409],
                'cancel_rfq' => [409, 403],
                'view_contact' => [409, 409],
            ],
            RfqStatus::Expired->value => [
                'submit_v1' => [403, 409],
                'counter' => [409, 409],
                'reject_quotation' => [409, 409],
                'confirm' => [409, 409],
                'reject_rfq' => [403, 409],
                'cancel_rfq' => [409, 403],
                'view_contact' => [409, 409],
            ],
            RfqStatus::Cancelled->value => [
                'submit_v1' => [403, 409],
                'counter' => [409, 409],
                'reject_quotation' => [409, 409],
                'confirm' => [409, 409],
                'reject_rfq' => [403, 409],
                'cancel_rfq' => [409, 403],
                'view_contact' => [409, 409],
            ],
        ];

        foreach (RfqStatus::cases() as $status) {
            foreach ($expectations[$status->value] as $action => [$traderCode, $farmerCode]) {
                $matrix["{$status->value} | {$action} | trader => {$traderCode}"] = [$status, $action, 'trader', $traderCode];
                $matrix["{$status->value} | {$action} | farmer => {$farmerCode}"] = [$status, $action, 'farmer', $farmerCode];
            }
        }

        return $matrix;
    }

    #[DataProvider('stateActionActorMatrixProvider')]
    public function test_state_machine_matrix_enforces_exact_http_status(
        RfqStatus $status,
        string $action,
        string $actorSide,
        int $expectedHttpStatus,
    ): void {
        $ctx = $this->createFixture();
        $needsQuotation = in_array($action, ['counter', 'reject_quotation', 'confirm'], true)
            || ! in_array($status, [RfqStatus::New, RfqStatus::Sent], true);
        [$rfqId, $quotationId] = $this->seedRfqInState($status, $ctx, $needsQuotation);

        $actor = $actorSide === 'trader' ? $ctx['trader'] : $ctx['farmer'];
        $token = $actor->createToken('matrix-token')->plainTextToken;

        $response = match ($action) {
            'submit_v1' => $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
                'unit_price' => 1450000,
                'quantity_kg' => '25.000',
            ]),
            'counter' => $this->withToken($token)->postJson("/api/v1/quotations/{$quotationId}/counter", [
                'unit_price' => 1390000,
                'quantity_kg' => '25.000',
            ]),
            'reject_quotation' => $this->withToken($token)->postJson("/api/v1/quotations/{$quotationId}/reject", [
                'reason' => 'Điều kiện giá chưa phù hợp đợt này.',
            ]),
            'confirm' => $this->withToken($token)->postJson("/api/v1/quotations/{$quotationId}/confirm"),
            'reject_rfq' => $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/reject", [
                'reason' => 'Hộ nuôi hiện chưa sẵn sàng giao.',
            ]),
            'cancel_rfq' => $this->withToken($token)->postJson("/api/v1/rfqs/{$rfqId}/cancel", [
                'reason' => 'Đổi kế hoạch nhập hàng.',
            ]),
            'view_contact' => $this->withToken($token)->getJson("/api/v1/rfqs/{$rfqId}/contact"),
            default => throw new \InvalidArgumentException("Unknown action: {$action}"),
        };

        $response->assertStatus($expectedHttpStatus);
    }

    /**
     * @param  array{farmer: User, trader: User, listing: SupplyListing}  $ctx
     * @return array{0: int, 1: int}
     */
    private function seedRfqInState(RfqStatus $status, array $ctx, bool $createQuotation = true): array
    {
        $now = now();
        $rfqId = DB::table('rfqs')->insertGetId([
            'code' => 'RFQ-20261220-MTX'.str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT),
            'listing_id' => $ctx['listing']->id,
            'buyer_id' => $ctx['trader']->id,
            'seller_farm_id' => $ctx['listing']->farm_id,
            'species_id' => $ctx['listing']->species_id,
            'size_grade_id' => $ctx['listing']->size_grade_id,
            'requested_quantity_kg' => '25.000',
            'target_unit_price' => 1400000,
            'status' => $status->value,
            'sent_at' => $now->copy()->subHours(2),
            'expires_at' => $now->copy()->addDays(5),
            'closed_at' => in_array($status, [RfqStatus::Rejected, RfqStatus::Expired, RfqStatus::Cancelled], true) ? $now->copy()->subMinute() : null,
            'created_at' => $now->copy()->subHours(2),
            'updated_at' => $now->copy()->subHour(),
        ]);

        if (! $createQuotation) {
            return [$rfqId, 0];
        }

        // Tạo 1 quotation nhất quán với trạng thái RFQ để test các endpoint gắn với {quotation}
        $quoteSide = $status === RfqStatus::Responding ? QuotationSide::Buyer : QuotationSide::Seller;
        $quoteProposer = $quoteSide === QuotationSide::Buyer ? $ctx['trader']->id : $ctx['farmer']->id;
        $quoteStatus = match ($status) {
            RfqStatus::Quoted, RfqStatus::Responding => QuotationStatus::Sent,
            RfqStatus::Accepted => QuotationStatus::Accepted,
            RfqStatus::Rejected => QuotationStatus::Rejected,
            RfqStatus::Expired => QuotationStatus::Expired,
            RfqStatus::Cancelled => QuotationStatus::Withdrawn,
            default => QuotationStatus::Countered,
        };

        $quotationId = DB::table('quotations')->insertGetId([
            'rfq_id' => $rfqId,
            'version_no' => 1,
            'proposed_by' => $quoteProposer,
            'proposer_side' => $quoteSide->value,
            'unit_price' => 1450000,
            'quantity_kg' => '25.000',
            'valid_until' => $now->copy()->addDays(2),
            'status' => $quoteStatus->value,
            'responded_by' => $quoteStatus === QuotationStatus::Sent ? null : $ctx['trader']->id,
            'responded_at' => $quoteStatus === QuotationStatus::Sent ? null : $now->copy()->subMinute(),
            'created_at' => $now->copy()->subHour(),
        ]);

        return [$rfqId, $quotationId];
    }

    /**
     * @return array{farmer: User, trader: User, listing: SupplyListing}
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
            'full_name' => 'Hộ nuôi Matrix',
            'email' => 'mtx-farmer@example.test',
            'phone' => '0905888111',
            'password' => 'Password123!',
        ]);
        $farmer->role_id = $farmerRole->id;
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $trader = new User([
            'full_name' => 'Thương lái Matrix',
            'email' => 'mtx-trader@example.test',
            'phone' => '0905888222',
            'password' => 'Password123!',
        ]);
        $trader->role_id = $traderRole->id;
        $trader->status = UserStatus::Active;
        $trader->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Matrix 1',
            'representative_name' => 'Nguyễn Văn Matrix',
            'phone' => '0905888111',
            'address' => 'Xuân Đài, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->save();

        $listing = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm Matrix',
            'reference_price' => 1450000,
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now()->subDay();
        $listing->save();

        return compact('farmer', 'trader', 'listing');
    }
}
