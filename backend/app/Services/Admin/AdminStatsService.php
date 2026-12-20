<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\FarmVerificationStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleCode;
use App\Enums\SupplyListingStatus;
use App\Enums\UserStatus;
use App\Enums\VerificationRequestStatus;
use App\Models\Farm;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Rfq;
use App\Models\SupplyListing;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AdminStatsService
{
    /**
     * Tổng hợp chỉ số KPI thực tế từ CSDL (FR52). Không dùng dữ liệu giả.
     *
     * @return array<string, mixed>
     */
    public function getStats(): array
    {
        $byRole = [
            RoleCode::Farmer->value => 0,
            RoleCode::Trader->value => 0,
            RoleCode::Customer->value => 0,
            RoleCode::Admin->value => 0,
        ];

        /** @var array<string, int|string> $roleCounts */
        $roleCounts = DB::table('users')
            ->join('roles', 'users.role_id', '=', 'roles.id')
            ->whereNull('users.deleted_at')
            ->selectRaw('roles.code as role_code, COUNT(*) as cnt')
            ->groupBy('roles.code')
            ->pluck('cnt', 'role_code')
            ->all();

        foreach ($roleCounts as $code => $count) {
            if (array_key_exists($code, $byRole)) {
                $byRole[$code] = (int) $count;
            }
        }

        $usersTotal = User::query()->count();
        $usersLocked = User::query()->where('status', UserStatus::Locked->value)->count();

        $farmsTotal = Farm::query()->count();
        $farmsVerified = Farm::query()->where('verification_status', FarmVerificationStatus::Verified->value)->count();
        $farmsPending = Farm::query()->where('verification_status', FarmVerificationStatus::Pending->value)->count();
        $pendingVerifRequests = VerificationRequest::query()
            ->where('status', VerificationRequestStatus::Pending->value)
            ->count();

        $listingsTotal = SupplyListing::query()->count();
        $listingsOpen = SupplyListing::query()->where('status', SupplyListingStatus::Open->value)->count();
        $listingsPending = SupplyListing::query()->where('status', SupplyListingStatus::PendingReview->value)->count();
        $listingsSoldOut = SupplyListing::query()->where('status', SupplyListingStatus::SoldOut->value)->count();

        $rfqsTotal = Rfq::query()->count();
        $rfqsActive = Rfq::query()->whereIn('status', RfqStatus::activeValues())->count();
        $rfqsAccepted = Rfq::query()->where('status', RfqStatus::Accepted->value)->count();

        $ordersTotal = Order::query()->count();
        $ordersCompleted = Order::query()->where('order_status', OrderStatus::Completed->value)->count();
        $ordersCancelled = Order::query()->where('order_status', OrderStatus::Cancelled->value)->count();
        $ordersActive = $ordersTotal - $ordersCompleted - $ordersCancelled;
        $totalConfirmedPaymentVnd = (int) OrderPayment::query()
            ->where('status', OrderPaymentStatus::Confirmed->value)
            ->sum('amount');

        $purchaseRequestsTotal = 0;
        $purchaseRequestsNew = 0;
        if (Schema::hasTable('purchase_requests')) {
            $purchaseRequestsTotal = (int) DB::table('purchase_requests')->count();
            $purchaseRequestsNew = (int) DB::table('purchase_requests')->where('status', 'new')->count();
        }

        return [
            'users' => [
                'total' => $usersTotal,
                'locked' => $usersLocked,
                'by_role' => $byRole,
            ],
            'farms' => [
                'total' => $farmsTotal,
                'verified' => $farmsVerified,
                'pending_verification' => $farmsPending,
                'pending_requests' => $pendingVerifRequests,
            ],
            'supply_listings' => [
                'total' => $listingsTotal,
                'open' => $listingsOpen,
                'pending_review' => $listingsPending,
                'sold_out' => $listingsSoldOut,
            ],
            'rfqs' => [
                'total' => $rfqsTotal,
                'active' => $rfqsActive,
                'accepted' => $rfqsAccepted,
            ],
            'orders' => [
                'total' => $ordersTotal,
                'active' => $ordersActive,
                'completed' => $ordersCompleted,
                'cancelled' => $ordersCancelled,
                'total_confirmed_payment_vnd' => $totalConfirmedPaymentVnd,
            ],
            'purchase_requests' => [
                'total' => $purchaseRequestsTotal,
                'new' => $purchaseRequestsNew,
            ],
        ];
    }
}
