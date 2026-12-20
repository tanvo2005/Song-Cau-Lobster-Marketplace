<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Data\Farm\CreateFarmData;
use App\Data\Supply\UploadedSupplyImageData;
use App\Data\Supply\UploadSupplyImagesData;
use App\Data\Verification\ReviewVerificationData;
use App\Data\Verification\SubmitVerificationData;
use App\Data\Verification\UploadedVerificationDocumentData;
use App\Enums\FarmVerificationStatus;
use App\Enums\RaftLocationVisibility;
use App\Enums\RaftStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleCode;
use App\Enums\SupplyListingStatus;
use App\Enums\UserStatus;
use App\Enums\VerificationDocumentType;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ServiceTemporarilyUnavailableException;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Farm;
use App\Models\LobsterSpecies;
use App\Models\Raft;
use App\Models\Role;
use App\Models\SizeGrade;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Farm\FarmService;
use App\Services\Raft\RaftService;
use App\Services\Rfq\RfqExpirationService;
use App\Services\Supply\SupplyImageService;
use App\Services\Verification\VerificationService;
use App\Support\TransactionRunner;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PDOException;
use RuntimeException;
use Tests\TestCase;

final class ConcurrencyHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_transaction_runner_retries_on_mysql_deadlock_and_logs_warning(): void
    {
        Log::spy();

        /** @var TransactionRunner $runner */
        $runner = $this->app->make(TransactionRunner::class);

        $calls = 0;
        $result = $runner->run(function () use (&$calls): string {
            $calls++;
            if ($calls === 1) {
                $pdo = new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock');
                $pdo->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

                throw new QueryException('mysql', 'update rfqs', [], $pdo);
            }

            return 'recovered';
        }, 'test.deadlock.retry', 3);

        $this->assertSame('recovered', $result);
        $this->assertSame(2, $calls);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(static function (string $message, array $context): bool {
                return str_contains(strtolower($message), 'deadlock')
                    && ($context['operation'] ?? null) === 'test.deadlock.retry'
                    && ($context['attempt'] ?? null) === 1
                    && ($context['max_attempts'] ?? null) === 3
                    && ($context['driver_code'] ?? null) === 1213;
            });
    }

    public function test_transaction_runner_maps_exhausted_deadlock_retries_to_503_json_without_accept_header(): void
    {
        Log::spy();

        Route::post('/api/v1/_test/deadlock-exhausted', function (TransactionRunner $runner) {
            return $runner->run(static function (): never {
                $pdo = new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock');
                $pdo->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

                throw new QueryException('mysql', 'update rfqs', [], $pdo);
            }, 'test.deadlock.exhaust', 2);
        });

        $this->post('/api/v1/_test/deadlock-exhausted')
            ->assertStatus(503)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'message' => __('rfq.service_temporarily_unavailable'),
            ]);

        Log::shouldHaveReceived('warning')->once();
        Log::shouldHaveReceived('error')->once();
    }

    public function test_transaction_runner_does_not_retry_non_deadlock_exceptions(): void
    {
        /** @var TransactionRunner $runner */
        $runner = $this->app->make(TransactionRunner::class);

        $calls = 0;
        try {
            $runner->run(function () use (&$calls): never {
                $calls++;
                throw new BusinessConflictException('Conflict');
            }, 'test.no_retry_409', 3);
            $this->fail('Expected BusinessConflictException');
        } catch (BusinessConflictException) {
            $this->assertSame(1, $calls);
        }

        $dupCalls = 0;
        try {
            $runner->run(function () use (&$dupCalls): never {
                $dupCalls++;
                $pdo = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry');
                $pdo->errorInfo = ['23000', 1062, 'Duplicate entry'];

                throw new QueryException('mysql', 'insert rfqs', [], $pdo);
            }, 'test.no_retry_1062', 3);
            $this->fail('Expected QueryException');
        } catch (QueryException) {
            $this->assertSame(1, $dupCalls);
        }

        $this->assertTrue(class_exists(ServiceTemporarilyUnavailableException::class));
    }

    public function test_all_five_audited_services_obey_pk_only_lock_contract_without_range_or_non_pk_locks(): void
    {
        Storage::fake('public');
        Storage::fake('private');
        $this->seed(CatalogSeeder::class);

        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $sizeGrade = SizeGrade::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $farmerRole = Role::query()->where('code', RoleCode::Farmer->value)->firstOrFail();
        $adminRole = Role::query()->where('code', RoleCode::Admin->value)->firstOrFail();

        $farmer = new User([
            'full_name' => 'Hộ Lock Audit',
            'email' => 'lock-audit-farmer@example.test',
            'phone' => '0905123001',
            'password' => 'Password123!',
        ]);
        $farmer->role_id = $farmerRole->id;
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $admin = new User([
            'full_name' => 'Admin Lock Audit',
            'email' => 'lock-audit-admin@example.test',
            'phone' => '0905123002',
            'password' => 'Password123!',
        ]);
        $admin->role_id = $adminRole->id;
        $admin->status = UserStatus::Active;
        $admin->save();

        // 1. FarmService::createFarm -> phải khóa PK users, không khóa UK chưa tồn tại trên farms
        /** @var FarmService $farmService */
        $farmService = $this->app->make(FarmService::class);
        $farm = null;
        $createFarmSql = $this->captureSql(function () use ($farmService, $farmer, $area, &$farm): void {
            $farm = $farmService->createFarm($farmer, new CreateFarmData(
                name: 'Hộ nuôi Lock Audit',
                representativeName: 'Nguyễn Văn Lock',
                phone: '0905123001',
                address: 'Xuân Đài, Sông Cầu',
                areaId: $area->id,
                description: null,
            ));
        });
        $this->assertInstanceOf(Farm::class, $farm);
        $this->assertNoRangeOrNonPkLocks($createFarmSql, 'FarmService::createFarm');

        // 2. RaftService::deactivateRaft -> khóa rafts PK rồi khóa từng supply_listings theo PK (không ORDER BY ... FOR UPDATE)
        $raft = new Raft([
            'code' => 'BE-LCK-01',
            'name' => 'Bè Lock',
            'area_id' => $area->id,
        ]);
        $raft->farm_id = $farm->id;
        $raft->status = RaftStatus::Active;
        $raft->location_visibility = RaftLocationVisibility::AreaOnly;
        $raft->save();

        $listing = new SupplyListing([
            'raft_id' => $raft->id,
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Tôm Lock Audit',
            'reference_price' => 1400000,
            'expected_quantity_kg' => '50.000',
            'available_quantity_kg' => '50.000',
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->published_at = now();
        $listing->save();

        /** @var RaftService $raftService */
        $raftService = $this->app->make(RaftService::class);
        $deactivateSql = $this->captureSql(function () use ($raftService, $raft, $farmer): void {
            $raftService->deactivateRaft($raft, $farmer->id, '127.0.0.1');
        });
        $this->assertNoRangeOrNonPkLocks($deactivateSql, 'RaftService::deactivateRaft');
        $this->assertSame(SupplyListingStatus::PendingReview, $listing->fresh()->status);

        // 3 & 4. SupplyImageService::uploadImages & deleteImage -> không khóa range trên supply_images
        $listing->status = SupplyListingStatus::Draft;
        $listing->save();

        /** @var SupplyImageService $imageService */
        $imageService = $this->app->make(SupplyImageService::class);
        $file1 = UploadedFile::fake()->createWithContent('a.jpg', "\xFF\xD8\xFF\xE0".str_repeat('0', 32));
        $file2 = UploadedFile::fake()->createWithContent('b.jpg', "\xFF\xD8\xFF\xE0".str_repeat('0', 32));
        $uploaded = null;
        $uploadSql = $this->captureSql(function () use ($imageService, $listing, $file1, $file2, &$uploaded): void {
            $uploaded = $imageService->uploadImages($listing, new UploadSupplyImagesData([
                new UploadedSupplyImageData($file1, 'image/jpeg', 'jpg'),
                new UploadedSupplyImageData($file2, 'image/jpeg', 'jpg'),
            ]));
        });
        $this->assertNotNull($uploaded);
        $this->assertNoRangeOrNonPkLocks($uploadSql, 'SupplyImageService::uploadImages');

        $coverImg = $uploaded->images[0];
        $deleteSql = $this->captureSql(function () use ($imageService, $listing, $coverImg): void {
            $imageService->deleteImage($listing, $coverImg);
        });
        $this->assertNoRangeOrNonPkLocks($deleteSql, 'SupplyImageService::deleteImage');

        // 5. VerificationService::submitVerification & approveRequest -> khóa farms PK trước verification_requests PK
        /** @var VerificationService $verifService */
        $verifService = $this->app->make(VerificationService::class);
        $docFile = UploadedFile::fake()->createWithContent('cccd.jpg', "\xFF\xD8\xFF\xE0".str_repeat('0', 32));
        $verifReq = null;
        $submitVerifSql = $this->captureSql(function () use ($verifService, $farmer, $docFile, &$verifReq): void {
            $verifReq = $verifService->submitVerification($farmer, new SubmitVerificationData(
                documents: [new UploadedVerificationDocumentData($docFile, VerificationDocumentType::IdCard, 'image/jpeg', 'jpg', 'cccd.jpg')],
                ipAddress: '127.0.0.1',
            ));
        });
        $this->assertNotNull($verifReq);
        $this->assertNoRangeOrNonPkLocks($submitVerifSql, 'VerificationService::submitVerification');

        $approveVerifSql = $this->captureSql(function () use ($verifService, $admin, $verifReq): void {
            $verifService->approveRequest($admin, $verifReq, new ReviewVerificationData(
                reviewNote: 'Hồ sơ hợp lệ',
                ipAddress: '127.0.0.1',
            ));
        });
        $this->assertNoRangeOrNonPkLocks($approveVerifSql, 'VerificationService::approveRequest');

        // Kiểm tra thứ tự khóa approveRequest: farms PK TRƯỚC verification_requests PK
        $farmLockIdx = null;
        $reqLockIdx = null;
        foreach ($approveVerifSql as $idx => $sql) {
            $lower = strtolower($sql);
            if (! str_contains($lower, 'for update')) {
                continue;
            }
            if ($farmLockIdx === null && str_contains($lower, 'from `farms`')) {
                $farmLockIdx = $idx;
            }
            if ($reqLockIdx === null && str_contains($lower, 'from `verification_requests`')) {
                $reqLockIdx = $idx;
            }
        }
        $this->assertNotNull($farmLockIdx, 'approveRequest must lock farms by PK.');
        $this->assertNotNull($reqLockIdx, 'approveRequest must lock verification_requests by PK.');
        $this->assertLessThan($reqLockIdx, $farmLockIdx, 'approveRequest must lock farms BEFORE verification_requests.');
    }

    public function test_rfq_expire_stale_tracks_consecutive_failures_logs_critical_at_threshold_and_resets_on_clean_run(): void
    {
        config(['rfq.expire_failure_alert_threshold' => 3]);
        Cache::forget(RfqExpirationService::CONSECUTIVE_FAILURES_CACHE_KEY);
        Log::spy();

        $this->seed(CatalogSeeder::class);
        $area = Area::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $species = LobsterSpecies::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $sizeGrade = SizeGrade::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $farmerRole = Role::query()->where('code', RoleCode::Farmer->value)->firstOrFail();
        $traderRole = Role::query()->where('code', RoleCode::Trader->value)->firstOrFail();

        $farmer = new User(['full_name' => 'F', 'email' => 'cron-f@example.test', 'phone' => '0905111222', 'password' => 'Password123!']);
        $farmer->role_id = $farmerRole->id;
        $farmer->status = UserStatus::Active;
        $farmer->save();

        $trader = new User(['full_name' => 'T', 'email' => 'cron-t@example.test', 'phone' => '0905111333', 'password' => 'Password123!']);
        $trader->role_id = $traderRole->id;
        $trader->status = UserStatus::Active;
        $trader->save();

        $farm = new Farm(['name' => 'Farm Cron', 'representative_name' => 'F', 'phone' => '0905111222', 'address' => 'SC', 'area_id' => $area->id]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = FarmVerificationStatus::Verified;
        $farm->save();

        $listing = new SupplyListing([
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'title' => 'Cron Listing',
            'reference_price' => 1400000,
            'expected_quantity_kg' => '50.000',
            'available_quantity_kg' => '50.000',
        ]);
        $listing->farm_id = $farm->id;
        $listing->area_id = $area->id;
        $listing->status = SupplyListingStatus::Open;
        $listing->save();

        DB::table('rfqs')->insert([
            'code' => 'RFQ-20261220-CRN01',
            'listing_id' => $listing->id,
            'buyer_id' => $trader->id,
            'seller_farm_id' => $farm->id,
            'species_id' => $species->id,
            'size_grade_id' => $sizeGrade->id,
            'requested_quantity_kg' => '10.000',
            'status' => RfqStatus::Sent->value,
            'sent_at' => now()->subDays(10),
            'expires_at' => now()->subHour(),
            'created_at' => now()->subDays(10),
            'updated_at' => now()->subDays(10),
        ]);

        /** @var RfqExpirationService $service */
        $service = $this->app->make(RfqExpirationService::class);

        AuditLog::creating(static function (): never {
            throw new RuntimeException('Simulated cron audit failure');
        });
        try {
            $service->expireStale(RfqExpirationService::TRIGGER_SCHEDULE);
            $this->assertSame(1, (int) Cache::get(RfqExpirationService::CONSECUTIVE_FAILURES_CACHE_KEY));

            $service->expireStale(RfqExpirationService::TRIGGER_SCHEDULE);
            $this->assertSame(2, (int) Cache::get(RfqExpirationService::CONSECUTIVE_FAILURES_CACHE_KEY));

            $service->expireStale(RfqExpirationService::TRIGGER_SCHEDULE);
            $this->assertSame(3, (int) Cache::get(RfqExpirationService::CONSECUTIVE_FAILURES_CACHE_KEY));
        } finally {
            AuditLog::flushEventListeners();
            AuditLog::boot();
        }

        Log::shouldHaveReceived('critical')
            ->once()
            ->withArgs(static function (string $message, array $context): bool {
                return str_contains(strtolower($message), 'rfq:expire-stale')
                    && ($context['consecutive_failures'] ?? null) === 3
                    && ($context['threshold'] ?? null) === 3;
            });

        // Lượt chạy sạch kế tiếp phải reset bộ đếm về 0
        $clean = $service->expireStale(RfqExpirationService::TRIGGER_SCHEDULE);
        $this->assertSame(0, $clean->failed);
        $this->assertSame(1, $clean->expiredRfqs);
        $this->assertSame(0, (int) Cache::get(RfqExpirationService::CONSECUTIVE_FAILURES_CACHE_KEY));
    }

    /**
     * @return list<string>
     */
    private function captureSql(callable $callback): array
    {
        /** @var list<string> $queries */
        $queries = [];
        $listening = true;

        DB::listen(static function (QueryExecuted $query) use (&$queries, &$listening): void {
            if ($listening) {
                $queries[] = $query->sql;
            }
        });

        try {
            $callback();
        } finally {
            $listening = false;
        }

        return $queries;
    }

    /**
     * @param  list<string>  $sqlLog
     */
    private function assertNoRangeOrNonPkLocks(array $sqlLog, string $operation): void
    {
        foreach ($sqlLog as $sql) {
            $lower = strtolower($sql);
            if (! str_contains($lower, 'for update') && ! str_contains($lower, 'for share') && ! str_contains($lower, 'lock in share mode')) {
                continue;
            }

            $this->assertStringNotContainsString(
                'order by',
                $lower,
                "{$operation}: CẤM khóa đọc theo khoảng có ORDER BY: {$sql}",
            );

            $hasPkFilter = preg_match('/`[a-z_]+`\.`id`\s*=\s*\?/', $lower) === 1;
            $this->assertTrue(
                $hasPkFilter,
                "{$operation}: Mọi câu khóa FOR UPDATE phải lọc theo khóa chính (`table`.`id` = ?): {$sql}",
            );
        }
    }
}
