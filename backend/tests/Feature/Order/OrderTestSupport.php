<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait OrderTestSupport
{
    protected function makeUser(RoleCode $roleCode, UserStatus $status = UserStatus::Active): User
    {
        $role = Role::where('code', $roleCode->value)->firstOrFail();

        $user = new User;
        $user->role_id = $role->id;
        $user->full_name = 'User '.$roleCode->value.' '.Str::upper(Str::random(4));
        $user->email = strtolower($roleCode->value).'_'.Str::lower(Str::random(8)).'@sclobster.test';
        $user->phone = '0905'.random_int(100000, 999999);
        $user->password = Hash::make('Password@123');
        $user->status = $status;
        $user->save();

        return $user;
    }

    /**
     * @return array{
     *     farmer: User,
     *     trader: User,
     *     farm: Farm,
     *     listing: SupplyListing,
     *     rfq: Rfq,
     *     quotation: ?Quotation
     * }
     */
    protected function seedAcceptedAgreement(
        string $availableKg = '100.000',
        string $agreedKg = '40.500',
        int $agreedPrice = 1500000,
        SupplyListingStatus $listingStatus = SupplyListingStatus::Open,
        RfqStatus $rfqStatus = RfqStatus::Accepted,
    ): array {
        $farmer = $this->makeUser(RoleCode::Farmer);
        $trader = $this->makeUser(RoleCode::Trader);

        $area = Area::query()->first() ?? Area::query()->create([
            'code' => 'WARD_'.Str::upper(Str::random(5)),
            'name' => 'Phường Xuân Đài',
            'level' => 'ward',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $species = LobsterSpecies::query()->first() ?? LobsterSpecies::query()->create([
            'code' => 'SP_'.Str::upper(Str::random(5)),
            'name' => 'Tôm hùm bông',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $sizeGrade = SizeGrade::query()->first() ?? SizeGrade::query()->create([
            'code' => 'SG_'.Str::upper(Str::random(5)),
            'name' => '500-699g/con',
            'min_weight_g' => 500,
            'max_weight_g' => 699,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $farm = new Farm;
        $farm->owner_user_id = $farmer->id;
        $farm->name = 'Hộ nuôi Xuân Đài '.Str::upper(Str::random(3));
        $farm->representative_name = $farmer->full_name;
        $farm->phone = '0905111222';
        $farm->address = 'Phường Xuân Đài, Sông Cầu';
        $farm->area_id = $area->id;
        $farm->save();

        $listing = new SupplyListing;
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->species_id = $species->id;
        $listing->size_grade_id = $sizeGrade->id;
        $listing->title = 'Tôm hùm bông Xuân Đài loại 1';
        $listing->reference_price = 1550000;
        $listing->expected_quantity_kg = '120.000';
        $listing->available_quantity_kg = $availableKg;
        $listing->status = $listingStatus;
        $listing->save();

        $rfq = new Rfq;
        $rfq->code = 'RFQ-20261221-'.Str::upper(Str::random(6));
        $rfq->listing_id = $listing->id;
        $rfq->buyer_id = $trader->id;
        $rfq->seller_farm_id = $farm->id;
        $rfq->species_id = $species->id;
        $rfq->size_grade_id = $sizeGrade->id;
        $rfq->requested_quantity_kg = $agreedKg;
        $rfq->status = $rfqStatus;
        $rfq->sent_at = now()->subHours(2);
        $rfq->expires_at = now()->addDays(7);
        $rfq->save();

        $quotation = null;
        if ($rfqStatus === RfqStatus::Accepted) {
            $quotation = new Quotation;
            $quotation->rfq_id = $rfq->id;
            $quotation->version_no = 1;
            $quotation->proposed_by = $farmer->id;
            $quotation->proposer_side = QuotationSide::Seller;
            $quotation->unit_price = $agreedPrice;
            $quotation->quantity_kg = $agreedKg;
            $quotation->delivery_terms = 'Giao tại bến Xuân Đài';
            $quotation->payment_terms = 'Chuyển khoản ngoại tuyến sau cân';
            $quotation->delivery_date = now()->addDays(3)->format('Y-m-d');
            $quotation->valid_until = now()->addDays(3);
            $quotation->status = QuotationStatus::Accepted;
            $quotation->responded_by = $trader->id;
            $quotation->responded_at = now()->subHour();
            $quotation->save();
        }

        return compact('farmer', 'trader', 'farm', 'listing', 'rfq', 'quotation');
    }
}
