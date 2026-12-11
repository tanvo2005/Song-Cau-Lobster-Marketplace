<?php

declare(strict_types=1);

namespace Tests\Feature\Verification;

use App\Enums\FarmVerificationStatus;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\Farm;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class VerificationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_tables_columns_defaults_and_indexes_match_schema(): void
    {
        $this->assertTrue(Schema::hasTable('verification_requests'));
        $this->assertTrue(Schema::hasColumns('verification_requests', [
            'id',
            'farm_id',
            'status',
            'submitted_at',
            'reviewed_by',
            'reviewed_at',
            'review_note',
            'pending_farm_id',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasTable('verification_documents'));
        $this->assertTrue(Schema::hasColumns('verification_documents', [
            'id',
            'request_id',
            'doc_type',
            'storage_disk',
            'storage_path',
            'original_name',
            'mime_type',
            'size_bytes',
            'created_at',
        ]));

        /** @var object{COLUMN_DEFAULT: string|null, IS_NULLABLE: string}|null $diskColumn */
        $diskColumn = DB::selectOne(
            'SELECT COLUMN_DEFAULT, IS_NULLABLE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [DB::getDatabaseName(), 'verification_documents', 'storage_disk']
        );

        $this->assertNotNull($diskColumn);
        $this->assertSame('NO', strtoupper($diskColumn->IS_NULLABLE));
        $this->assertSame('private', $diskColumn->COLUMN_DEFAULT);

        /** @var list<object{INDEX_NAME: string, NON_UNIQUE: int|string}> $reqIndexes */
        $reqIndexes = DB::select(
            'SELECT INDEX_NAME, NON_UNIQUE
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'verification_requests']
        );

        $reqIndexMap = [];
        foreach ($reqIndexes as $index) {
            $reqIndexMap[$index->INDEX_NAME] = (int) $index->NON_UNIQUE;
        }

        $this->assertArrayHasKey('uq_verif_one_pending', $reqIndexMap);
        $this->assertSame(0, $reqIndexMap['uq_verif_one_pending']);
        $this->assertArrayHasKey('idx_verif_queue', $reqIndexMap);

        /** @var list<object{INDEX_NAME: string}> $docIndexes */
        $docIndexes = DB::select(
            'SELECT INDEX_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'verification_documents']
        );

        $docIndexNames = array_map(static fn (object $i): string => $i->INDEX_NAME, $docIndexes);
        $this->assertContains('idx_vdoc_request', $docIndexNames);
    }

    public function test_generated_pending_farm_id_enforces_single_pending_and_allows_resubmission_after_reject(): void
    {
        $this->assertTrue(Schema::hasTable('verification_requests'));

        $farm = $this->createFarm('verif-pending@example.test');
        $now = now();

        $firstId = DB::table('verification_requests')->insertGetId([
            'farm_id' => $farm->id,
            'status' => 'pending',
            'submitted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertSame(
            $farm->id,
            (int) DB::table('verification_requests')->where('id', $firstId)->value('pending_farm_id')
        );

        DB::table('verification_requests')->where('id', $firstId)->update([
            'status' => 'rejected',
            'review_note' => 'Ảnh mờ',
        ]);

        $this->assertNull(
            DB::table('verification_requests')->where('id', $firstId)->value('pending_farm_id')
        );

        $secondId = DB::table('verification_requests')->insertGetId([
            'farm_id' => $farm->id,
            'status' => 'pending',
            'submitted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertGreaterThan($firstId, $secondId);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('uq_verif_one_pending');

        DB::table('verification_requests')->insert([
            'farm_id' => $farm->id,
            'status' => 'pending',
            'submitted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function test_verification_requests_farm_id_enforces_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('verification_requests'));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_verif_farm');

        DB::table('verification_requests')->insert([
            'farm_id' => 999999999,
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
    }

    public function test_verification_requests_reviewed_by_enforces_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('verification_requests'));

        $farm = $this->createFarm('verif-reviewer-fk@example.test');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_verif_reviewer');

        DB::table('verification_requests')->insert([
            'farm_id' => $farm->id,
            'status' => 'rejected',
            'submitted_at' => now(),
            'reviewed_by' => 999999999,
        ]);
    }

    public function test_verification_requests_check_constraint_rejects_invalid_status(): void
    {
        $this->assertTrue(Schema::hasTable('verification_requests'));

        $farm = $this->createFarm('verif-ck-status@example.test');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ck_verif_status');

        DB::table('verification_requests')->insert([
            'farm_id' => $farm->id,
            'status' => 'verified',
            'submitted_at' => now(),
        ]);
    }

    public function test_verification_documents_request_id_enforces_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('verification_documents'));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_vdoc_request');

        DB::table('verification_documents')->insert([
            'request_id' => 999999999,
            'doc_type' => 'id_card',
            'storage_path' => 'verification/1/1/test.jpg',
        ]);
    }

    public function test_private_and_local_filesystem_disks_disable_direct_serving(): void
    {
        $privateDisk = config('filesystems.disks.private');

        $this->assertIsArray($privateDisk);
        $this->assertSame('local', $privateDisk['driver'] ?? null);
        $this->assertSame(storage_path('app/private'), $privateDisk['root'] ?? null);
        $this->assertFalse($privateDisk['serve'] ?? true);
        $this->assertSame('private', $privateDisk['visibility'] ?? null);
        $this->assertFalse(config('filesystems.disks.local.serve'));
    }

    private function createFarm(string $email): Farm
    {
        $this->seed(CatalogSeeder::class);
        $areaId = (int) Area::query()->where('code', 'PHUONG_XUAN_DAI')->value('id');

        $user = new User([
            'full_name' => 'Verification Schema Farmer',
            'email' => $email,
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()->where('code', RoleCode::Farmer->value)->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        $farm = new Farm([
            'name' => 'Hộ nuôi Verification Schema',
            'representative_name' => 'Nguyễn Văn A',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);
        $farm->owner_user_id = $user->id;
        $farm->verification_status = FarmVerificationStatus::Unsubmitted;
        $farm->verified_at = null;
        $farm->save();

        return $farm;
    }
}
