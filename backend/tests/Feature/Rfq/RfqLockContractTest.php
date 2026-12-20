<?php

declare(strict_types=1);

namespace Tests\Feature\Rfq;

use App\Data\Rfq\SubmitQuotationData;
use App\Enums\FarmVerificationStatus;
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
use App\Services\Rfq\QuotationService;
use App\Services\Rfq\RfqExpirationService;
use App\Services\Rfq\RfqService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kiểm thử hợp đồng khóa toàn cục cho các thao tác ghi RFQ/Quotation (ADR-0006 §15, CONVENTIONS.md §2.3).
 *
 * Bộ assertion dùng lại cho S4-03b (submitInitialQuotation), S4-04 (counterQuotation),
 * và các lát tiếp theo S4-05a (reject/cancel), S4-06a (confirm):
 *  (a) Câu khóa rfqs (PK) PHẢI đến trước mọi câu khóa khác và trước mọi ghi lên rfqs/quotations.
 *  (b) Thứ tự khóa toàn cục: rfqs (PK) -> supply_listings (PK) -> quotations (PK).
 *  (c) Mọi câu khóa trên quotations PHẢI lọc theo khóa chính (`where `quotations`.`id` = ?`).
 *  (d) CẤM hoàn toàn câu khóa khoảng có `order by` hoặc `for share`/`lock in share mode` dạng range trên quotations.
 */
class RfqLockContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_submit_initial_quotation_obeys_global_lock_contract(): void
    {
        $ctx = $this->createFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-LCK001', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);

        /** @var QuotationService $service */
        $service = $this->app->make(QuotationService::class);

        $sqlLog = $this->captureSql(function () use ($service, $ctx, $rfqId): void {
            $service->submitInitialQuotation(
                farmer: $ctx['farmer'],
                rawRfqId: (string) $rfqId,
                data: new SubmitQuotationData(
                    unitPrice: 1450000,
                    quantityKg: '30.000',
                    deliveryTerms: 'Giao tại bến Xuân Thành',
                    paymentTerms: 'Chuyển khoản khi nhận hàng',
                    deliveryDate: now()->addDays(2)->format('Y-m-d'),
                    note: 'Báo giá V1 kiểm tra hợp đồng khóa',
                ),
                ipAddress: '127.0.0.1',
            );
        });

        $this->assertRfqWriteLockContract(
            capturedSql: $sqlLog,
            operationName: 'QuotationService::submitInitialQuotation',
            expectsSupplyListingLock: true,
            expectsQuotationPkLock: false,
        );
    }

    public function test_counter_quotation_obeys_global_lock_contract_for_both_sides(): void
    {
        $ctx = $this->createFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-LCK002', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);

        /** @var QuotationService $service */
        $service = $this->app->make(QuotationService::class);

        $v1 = $service->submitInitialQuotation(
            farmer: $ctx['farmer'],
            rawRfqId: (string) $rfqId,
            data: new SubmitQuotationData(
                unitPrice: 1500000,
                quantityKg: '30.000',
                deliveryTerms: 'Giao tại bến Xuân Thành',
                paymentTerms: 'Thanh toán khi cân xong',
                deliveryDate: now()->addDays(3)->format('Y-m-d'),
                note: 'V1',
            ),
            ipAddress: '127.0.0.1',
        );

        // Chiều 1: TRADER counter V1 -> V2
        $v2 = null;
        $traderCounterSql = $this->captureSql(function () use ($service, $ctx, $v1, &$v2): void {
            $v2 = $service->counterQuotation(
                user: $ctx['trader'],
                rawQuotationId: (string) $v1->id,
                data: new SubmitQuotationData(
                    unitPrice: 1400000,
                    quantityKg: '30.000',
                    deliveryTerms: 'Giao tại bến Xuân Thành',
                    paymentTerms: 'Thanh toán khi cân xong',
                    deliveryDate: now()->addDays(3)->format('Y-m-d'),
                    note: 'V2',
                ),
                ipAddress: '127.0.0.1',
            );
        });

        $this->assertNotNull($v2);
        $this->assertRfqWriteLockContract(
            capturedSql: $traderCounterSql,
            operationName: 'QuotationService::counterQuotation (TRADER)',
            expectsSupplyListingLock: true,
            expectsQuotationPkLock: true,
        );

        // Chiều 2: FARMER counter V2 -> V3
        $farmerCounterSql = $this->captureSql(function () use ($service, $ctx, $v2): void {
            $service->counterQuotation(
                user: $ctx['farmer'],
                rawQuotationId: (string) $v2->id,
                data: new SubmitQuotationData(
                    unitPrice: 1440000,
                    quantityKg: '30.000',
                    deliveryTerms: 'Giao tại bến Xuân Thành',
                    paymentTerms: 'Thanh toán khi cân xong',
                    deliveryDate: now()->addDays(3)->format('Y-m-d'),
                    note: 'V3',
                ),
                ipAddress: '127.0.0.1',
            );
        });

        $this->assertRfqWriteLockContract(
            capturedSql: $farmerCounterSql,
            operationName: 'QuotationService::counterQuotation (FARMER)',
            expectsSupplyListingLock: true,
            expectsQuotationPkLock: true,
        );
    }

    public function test_reject_quotation_obeys_global_lock_contract_without_locking_supply_listing(): void
    {
        $ctx = $this->createFixture();
        $rfqId = $this->insertRfq('RFQ-20261219-LCK003', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);

        /** @var QuotationService $quotationService */
        $quotationService = $this->app->make(QuotationService::class);

        $v1 = $quotationService->submitInitialQuotation(
            farmer: $ctx['farmer'],
            rawRfqId: (string) $rfqId,
            data: new SubmitQuotationData(
                unitPrice: 1500000,
                quantityKg: '30.000',
                deliveryTerms: null,
                paymentTerms: null,
                deliveryDate: null,
                note: null,
            ),
            ipAddress: '127.0.0.1',
        );

        $sqlLog = $this->captureSql(function () use ($quotationService, $ctx, $v1): void {
            $quotationService->rejectQuotation(
                user: $ctx['trader'],
                rawQuotationId: (string) $v1->id,
                reason: 'Giá không phù hợp ngân sách.',
                ipAddress: '127.0.0.1',
            );
        });

        $this->assertRfqWriteLockContract(
            capturedSql: $sqlLog,
            operationName: 'QuotationService::rejectQuotation',
            expectsSupplyListingLock: false,
            expectsQuotationPkLock: true,
            forbidsSupplyListingLock: true,
        );
    }

    public function test_reject_rfq_and_cancel_rfq_obey_global_lock_contract_and_plain_select_runs_after_rfq_lock(): void
    {
        $ctx = $this->createFixture();

        /** @var RfqService $rfqService */
        $rfqService = $this->app->make(RfqService::class);
        /** @var QuotationService $quotationService */
        $quotationService = $this->app->make(QuotationService::class);

        // 1. rejectRfq (ở trạng thái sent): chỉ khóa rfqs PK, không khóa supply_listings/quotations
        $rfq1Id = $this->insertRfq('RFQ-20261219-LCK004', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $rejectRfqSql = $this->captureSql(function () use ($rfqService, $ctx, $rfq1Id): void {
            $rfqService->rejectRfq(
                farmer: $ctx['farmer'],
                rawRfqId: (string) $rfq1Id,
                reason: 'Hộ tạm ngưng thu hoạch tuần này.',
                ipAddress: '127.0.0.1',
            );
        });

        $this->assertRfqWriteLockContract(
            capturedSql: $rejectRfqSql,
            operationName: 'RfqService::rejectRfq',
            expectsSupplyListingLock: false,
            expectsQuotationPkLock: false,
            forbidsSupplyListingLock: true,
        );

        // 2. cancelRfq (ở trạng thái quoted có V1 sent):
        //    (a) câu đầu tiên trong transaction là khóa rfqs PK
        //    (b) câu đọc thường quotations (không khóa) chạy SAU khi đã giữ khóa rfqs
        //    (c) sau đó mới khóa đúng 1 bản ghi quotation theo PK (`where quotations.id = ? ... for update`)
        //    (d) không khóa supply_listings, không UPDATE hàng loạt
        $rfq2Id = $this->insertRfq('RFQ-20261219-LCK005', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $quotationService->submitInitialQuotation(
            farmer: $ctx['farmer'],
            rawRfqId: (string) $rfq2Id,
            data: new SubmitQuotationData(
                unitPrice: 1480000,
                quantityKg: '30.000',
                deliveryTerms: null,
                paymentTerms: null,
                deliveryDate: null,
                note: null,
            ),
            ipAddress: '127.0.0.1',
        );

        $cancelSql = $this->captureSql(function () use ($rfqService, $ctx, $rfq2Id): void {
            $rfqService->cancelRfq(
                buyer: $ctx['trader'],
                rawRfqId: (string) $rfq2Id,
                reason: 'Đổi kế hoạch thu mua.',
                ipAddress: '127.0.0.1',
            );
        });

        $this->assertRfqWriteLockContract(
            capturedSql: $cancelSql,
            operationName: 'RfqService::cancelRfq',
            expectsSupplyListingLock: false,
            expectsQuotationPkLock: true,
            forbidsSupplyListingLock: true,
            requirePlainQuotationSelectAfterRfqLock: true,
        );
    }

    public function test_expire_stale_rfq_group_1_and_group_2_obey_global_lock_contract_without_bulk_updates(): void
    {
        $ctx = $this->createFixture();
        /** @var RfqExpirationService $expirationService */
        $expirationService = $this->app->make(RfqExpirationService::class);
        /** @var QuotationService $quotationService */
        $quotationService = $this->app->make(QuotationService::class);

        // Nhóm 1: RFQ sent quá hạn -> khóa rfqs PK, không khóa supply_listings, không UPDATE hàng loạt
        $rfq1Id = $this->insertRfq('RFQ-20261219-LCK006', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        DB::table('rfqs')->where('id', $rfq1Id)->update(['expires_at' => now()->subMinute()]);

        $group1Sql = $this->captureSql(function () use ($expirationService, $rfq1Id): void {
            $expirationService->expireSentRfq($rfq1Id, 'command');
        });

        $this->assertRfqWriteLockContract(
            capturedSql: $group1Sql,
            operationName: 'RfqExpirationService::expireSentRfq',
            expectsSupplyListingLock: false,
            expectsQuotationPkLock: false,
            forbidsSupplyListingLock: true,
        );

        // Nhóm 2: RFQ quoted có báo giá V1 quá hạn -> khóa rfqs PK -> khóa quotations PK, không khóa supply_listings, không UPDATE hàng loạt
        $rfq2Id = $this->insertRfq('RFQ-20261219-LCK007', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $v1 = $quotationService->submitInitialQuotation(
            farmer: $ctx['farmer'],
            rawRfqId: (string) $rfq2Id,
            data: new SubmitQuotationData(1450000, '20.000', null, null, null, null),
            ipAddress: '127.0.0.1',
        );
        DB::table('quotations')->where('id', $v1->id)->update(['valid_until' => now()->subMinute()]);

        $group2Sql = $this->captureSql(function () use ($expirationService, $rfq2Id, $v1): void {
            $expirationService->expireNegotiatingRfq($rfq2Id, $v1->id, 'schedule');
        });

        $this->assertRfqWriteLockContract(
            capturedSql: $group2Sql,
            operationName: 'RfqExpirationService::expireNegotiatingRfq',
            expectsSupplyListingLock: false,
            expectsQuotationPkLock: true,
            forbidsSupplyListingLock: true,
        );
    }

    public function test_confirm_quotation_obeys_global_lock_contract_for_both_sides(): void
    {
        $ctx = $this->createFixture();
        /** @var QuotationService $quotationService */
        $quotationService = $this->app->make(QuotationService::class);

        // Chiều 1: TRADER confirm V1 của hộ nuôi
        $rfq1Id = $this->insertRfq('RFQ-20261220-LCK008', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $v1 = $quotationService->submitInitialQuotation(
            farmer: $ctx['farmer'],
            rawRfqId: (string) $rfq1Id,
            data: new SubmitQuotationData(1450000, '30.000', null, null, null, null),
            ipAddress: '127.0.0.1',
        );

        $traderConfirmSql = $this->captureSql(function () use ($quotationService, $ctx, $v1): void {
            $quotationService->confirmQuotation($ctx['trader'], (string) $v1->id, '127.0.0.1');
        });

        $this->assertRfqWriteLockContract(
            capturedSql: $traderConfirmSql,
            operationName: 'QuotationService::confirmQuotation (TRADER)',
            expectsSupplyListingLock: true,
            expectsQuotationPkLock: true,
        );

        // Chiều 2: FARMER confirm V2 của thương lái
        $rfq2Id = $this->insertRfq('RFQ-20261220-LCK009', $ctx['listing'], $ctx['trader'], RfqStatus::Sent);
        $v1b = $quotationService->submitInitialQuotation(
            farmer: $ctx['farmer'],
            rawRfqId: (string) $rfq2Id,
            data: new SubmitQuotationData(1480000, '30.000', null, null, null, null),
            ipAddress: '127.0.0.1',
        );
        $v2b = $quotationService->counterQuotation(
            user: $ctx['trader'],
            rawQuotationId: (string) $v1b->id,
            data: new SubmitQuotationData(1420000, '30.000', null, null, null, null),
            ipAddress: '127.0.0.1',
        );

        $farmerConfirmSql = $this->captureSql(function () use ($quotationService, $ctx, $v2b): void {
            $quotationService->confirmQuotation($ctx['farmer'], (string) $v2b->id, '127.0.0.1');
        });

        $this->assertRfqWriteLockContract(
            capturedSql: $farmerConfirmSql,
            operationName: 'QuotationService::confirmQuotation (FARMER)',
            expectsSupplyListingLock: true,
            expectsQuotationPkLock: true,
        );
    }

    /**
     * @param  callable(): void  $callback
     * @return list<string>
     */
    private function captureSql(callable $callback): array
    {
        /** @var list<string> $queries */
        $queries = [];
        $recording = true;

        DB::listen(static function (QueryExecuted $event) use (&$queries, &$recording): void {
            if ($recording) {
                $queries[] = $event->sql;
            }
        });

        try {
            $callback();
        } finally {
            $recording = false;
        }

        return $queries;
    }

    /**
     * Hàm khẳng định hợp đồng khóa dùng lại được cho mọi thao tác ghi RFQ/Quotation
     * (S4-03b submitInitialQuotation, S4-04 counterQuotation, S4-05a reject/cancel, S4-06a confirm).
     *
     * @param  list<string>  $capturedSql
     */
    private function assertRfqWriteLockContract(
        array $capturedSql,
        string $operationName,
        bool $expectsSupplyListingLock,
        bool $expectsQuotationPkLock,
        bool $forbidsSupplyListingLock = false,
        bool $requirePlainQuotationSelectAfterRfqLock = false,
    ): void {
        $lockQueries = [];
        $firstWriteIndex = null;
        $firstPlainQuotationSelectIndex = null;
        $firstQuotationPkLockIndex = null;

        foreach ($capturedSql as $idx => $sql) {
            $normalized = strtolower(preg_replace('/\s+/', ' ', trim($sql)) ?? $sql);

            if (
                $firstWriteIndex === null
                && (
                    preg_match('/^(insert into|update)\s+`?(rfqs|quotations)`?/', $normalized) === 1
                )
            ) {
                $firstWriteIndex = $idx;
            }

            // Cấm UPDATE hàng loạt trên quotations không theo PK (`where `id` = ?`)
            if (preg_match('/^update\s+`?quotations`?/', $normalized) === 1) {
                $this->assertMatchesRegularExpression(
                    '/where\s+`?id`?\s*=\s*\?/',
                    $normalized,
                    "{$operationName}: cấm UPDATE hàng loạt trên quotations, chỉ cập nhật theo PK: {$normalized}"
                );
            }

            $isLocking = str_contains($normalized, 'for update')
                || str_contains($normalized, 'lock in share mode')
                || str_contains($normalized, 'for share');

            if (
                ! $isLocking
                && $firstPlainQuotationSelectIndex === null
                && str_contains($normalized, 'from `quotations`')
                && str_contains($normalized, '`status` = ?')
            ) {
                $firstPlainQuotationSelectIndex = $idx;
            }

            if ($isLocking) {
                $lockQueries[] = ['index' => $idx, 'sql' => $normalized];
            }
        }

        $this->assertNotEmpty($lockQueries, "{$operationName}: phải có ít nhất một câu khóa hàng.");

        // (a) Câu khóa ĐẦU TIÊN phải là khóa dòng rfqs theo khóa chính
        $firstLock = $lockQueries[0];
        $this->assertMatchesRegularExpression(
            '/from `rfqs` where `rfqs`\.`id` = \?.*for update$/',
            $firstLock['sql'],
            "{$operationName}: câu khóa đầu tiên phải khóa dòng rfqs theo khóa chính, thực tế: {$firstLock['sql']}"
        );

        if ($firstWriteIndex !== null) {
            $this->assertLessThan(
                $firstWriteIndex,
                $firstLock['index'],
                "{$operationName}: khóa dòng rfqs phải chạy trước mọi thao tác ghi lên rfqs/quotations."
            );
        }

        // Kiểm tra thứ tự khóa toàn cục: rfqs (rank 1) -> supply_listings (rank 2) -> quotations (rank 3)
        $lastRank = 0;
        $sawSupplyListingLock = false;
        $sawQuotationLock = false;

        foreach ($lockQueries as $lock) {
            $sql = $lock['sql'];

            // (d) CẤM tuyệt đối `order by` trong mọi câu khóa đọc
            $this->assertStringNotContainsString(
                'order by',
                $sql,
                "{$operationName}: cấm khóa đọc kèm ORDER BY (nguy cơ supremum gap lock): {$sql}"
            );

            if (str_contains($sql, 'from `rfqs`')) {
                $rank = 1;
                $this->assertMatchesRegularExpression(
                    '/where `rfqs`\.`id` = \?/',
                    $sql,
                    "{$operationName}: khóa rfqs phải dùng khóa chính: {$sql}"
                );
            } elseif (str_contains($sql, 'from `supply_listings`')) {
                $rank = 2;
                $sawSupplyListingLock = true;
                $this->assertMatchesRegularExpression(
                    '/where `supply_listings`\.`id` = \?/',
                    $sql,
                    "{$operationName}: khóa supply_listings phải dùng khóa chính: {$sql}"
                );
            } elseif (str_contains($sql, 'from `quotations`')) {
                $rank = 3;
                $sawQuotationLock = true;
                if ($firstQuotationPkLockIndex === null) {
                    $firstQuotationPkLockIndex = $lock['index'];
                }
                // (c) Mọi câu khóa trên quotations phải có dạng where `quotations`.`id` = ?
                $this->assertMatchesRegularExpression(
                    '/where `quotations`\.`id` = \?/',
                    $sql,
                    "{$operationName}: mọi câu khóa trên quotations phải theo khóa chính id = ?, thực tế: {$sql}"
                );
            } else {
                $this->fail("{$operationName}: phát hiện câu khóa ngoài hợp đồng: {$sql}");
            }

            $this->assertGreaterThanOrEqual(
                $lastRank,
                $rank,
                "{$operationName}: vi phạm thứ tự khóa toàn cục rfqs -> supply_listings -> quotations ở câu: {$sql}"
            );
            $lastRank = $rank;
        }

        if ($expectsSupplyListingLock) {
            $this->assertTrue($sawSupplyListingLock, "{$operationName}: kỳ vọng có khóa supply_listings theo PK.");
        }

        if ($forbidsSupplyListingLock) {
            $this->assertFalse($sawSupplyListingLock, "{$operationName}: không được khóa supply_listings theo Q-S4-5(c).");
        }

        if ($expectsQuotationPkLock) {
            $this->assertTrue($sawQuotationLock, "{$operationName}: kỳ vọng có khóa quotations theo PK.");
        }

        if ($requirePlainQuotationSelectAfterRfqLock) {
            $this->assertNotNull(
                $firstPlainQuotationSelectIndex,
                "{$operationName}: phải có truy vấn đọc thường (không khóa) để tìm id báo giá sent."
            );
            $this->assertGreaterThan(
                $firstLock['index'],
                $firstPlainQuotationSelectIndex,
                "{$operationName}: truy vấn đọc thường quotations phải chạy SAU khi đã giữ khóa rfqs."
            );
            $this->assertNotNull($firstQuotationPkLockIndex);
            $this->assertGreaterThan(
                $firstPlainQuotationSelectIndex,
                $firstQuotationPkLockIndex,
                "{$operationName}: khóa quotations theo PK phải chạy SAU khi tìm được id."
            );
        }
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

        $farmer = $this->createUser(RoleCode::Farmer, 'lock-farmer@example.test');
        $trader = $this->createUser(RoleCode::Trader, 'lock-trader@example.test');

        $farm = new Farm([
            'name' => 'Hộ nuôi Lock Contract',
            'representative_name' => 'Nguyễn Văn Khóa',
            'phone' => '0905888111',
            'address' => 'Xuân Thành, Sông Cầu',
            'area_id' => $area->id,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->save();

        $listing = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm hùm kiểm tra hợp đồng khóa',
            'reference_price' => 1420000,
            'expected_quantity_kg' => '100.000',
            'available_quantity_kg' => '80.000',
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now()->subDay();
        $listing->save();

        return [
            'farmer' => $farmer,
            'trader' => $trader,
            'listing' => $listing,
        ];
    }

    private function insertRfq(string $code, SupplyListing $listing, User $buyer, RfqStatus $status): int
    {
        $now = now();

        return DB::table('rfqs')->insertGetId([
            'code' => $code,
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_farm_id' => $listing->farm_id,
            'species_id' => $listing->species_id,
            'size_grade_id' => $listing->size_grade_id,
            'requested_quantity_kg' => '30.000',
            'target_unit_price' => 1350000,
            'status' => $status->value,
            'sent_at' => $now,
            'expires_at' => $now->copy()->addDays(7),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createUser(RoleCode $roleCode, string $email): User
    {
        $role = Role::query()->where('code', $roleCode->value)->firstOrFail();

        $user = new User([
            'full_name' => 'Người dùng '.$roleCode->value,
            'email' => $email,
            'phone' => '0905'.(string) random_int(100000, 999999),
            'password' => 'Password123!',
        ]);
        $user->role_id = $role->id;
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }
}
