<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class AuditLogSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_logs_table_columns_types_and_indexes_match_schema(): void
    {
        $this->assertTrue(Schema::hasTable('audit_logs'));
        $this->assertTrue(Schema::hasColumns('audit_logs', [
            'id',
            'actor_user_id',
            'action',
            'entity_type',
            'entity_id',
            'old_values',
            'new_values',
            'ip_address',
            'created_at',
        ]));

        /** @var list<object{COLUMN_NAME: string, DATA_TYPE: string, IS_NULLABLE: string, CHARACTER_MAXIMUM_LENGTH: int|string|null}> $columns */
        $columns = DB::select(
            'SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, CHARACTER_MAXIMUM_LENGTH
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [DB::getDatabaseName(), 'audit_logs']
        );

        $columnMap = [];
        foreach ($columns as $column) {
            $columnMap[$column->COLUMN_NAME] = $column;
        }

        $this->assertSame('YES', strtoupper($columnMap['actor_user_id']->IS_NULLABLE));

        $this->assertSame('varchar', strtolower($columnMap['action']->DATA_TYPE));
        $this->assertSame(60, (int) $columnMap['action']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('NO', strtoupper($columnMap['action']->IS_NULLABLE));

        $this->assertSame('varchar', strtolower($columnMap['entity_type']->DATA_TYPE));
        $this->assertSame(60, (int) $columnMap['entity_type']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('NO', strtoupper($columnMap['entity_type']->IS_NULLABLE));

        $this->assertSame('NO', strtoupper($columnMap['entity_id']->IS_NULLABLE));

        $this->assertSame('json', strtolower($columnMap['old_values']->DATA_TYPE));
        $this->assertSame('YES', strtoupper($columnMap['old_values']->IS_NULLABLE));

        $this->assertSame('json', strtolower($columnMap['new_values']->DATA_TYPE));
        $this->assertSame('YES', strtoupper($columnMap['new_values']->IS_NULLABLE));

        $this->assertSame('varchar', strtolower($columnMap['ip_address']->DATA_TYPE));
        $this->assertSame(45, (int) $columnMap['ip_address']->CHARACTER_MAXIMUM_LENGTH);
        $this->assertSame('YES', strtoupper($columnMap['ip_address']->IS_NULLABLE));

        $this->assertSame('timestamp', strtolower($columnMap['created_at']->DATA_TYPE));
        $this->assertSame('YES', strtoupper($columnMap['created_at']->IS_NULLABLE));

        /** @var list<object{INDEX_NAME: string, COLUMN_NAME: string, SEQ_IN_INDEX: int|string}> $indexes */
        $indexes = DB::select(
            'SELECT INDEX_NAME, COLUMN_NAME, SEQ_IN_INDEX
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
             ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [DB::getDatabaseName(), 'audit_logs']
        );

        $indexColumns = [];
        foreach ($indexes as $index) {
            $indexColumns[$index->INDEX_NAME][] = $index->COLUMN_NAME;
        }

        $this->assertSame(
            ['entity_type', 'entity_id', 'created_at'],
            $indexColumns['idx_audit_entity'] ?? []
        );
        $this->assertSame(
            ['actor_user_id', 'created_at'],
            $indexColumns['idx_audit_actor'] ?? []
        );
    }

    public function test_audit_logs_allows_null_actor_user_id_for_system_actions(): void
    {
        $this->assertTrue(Schema::hasTable('audit_logs'));

        $id = DB::table('audit_logs')->insertGetId([
            'actor_user_id' => null,
            'action' => 'listing.returned_to_pending_review',
            'entity_type' => 'supply_listing',
            'entity_id' => 10,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => null,
            'created_at' => now(),
        ]);

        $row = DB::table('audit_logs')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertNull($row->actor_user_id);
        $this->assertNull($row->old_values);
        $this->assertNull($row->new_values);
        $this->assertNull($row->ip_address);
    }

    public function test_audit_logs_actor_user_id_enforces_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('audit_logs'));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fk_audit_actor');

        DB::table('audit_logs')->insert([
            'actor_user_id' => 999999999,
            'action' => 'farm.verification.approve',
            'entity_type' => 'verification_request',
            'entity_id' => 1,
            'created_at' => now(),
        ]);
    }

    public function test_audit_logs_accepts_valid_actor_json_payloads_and_ipv6(): void
    {
        $this->assertTrue(Schema::hasTable('audit_logs'));

        $user = $this->createAdminUser('audit-schema@example.test');

        $id = DB::table('audit_logs')->insertGetId([
            'actor_user_id' => $user->id,
            'action' => 'farm.verification.approve',
            'entity_type' => 'verification_request',
            'entity_id' => 7,
            'old_values' => json_encode(['status' => 'pending'], JSON_THROW_ON_ERROR),
            'new_values' => json_encode(['status' => 'approved'], JSON_THROW_ON_ERROR),
            'ip_address' => '2001:0db8:85a3:0000:0000:8a2e:0370:7334',
            'created_at' => now(),
        ]);

        $row = DB::table('audit_logs')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame($user->id, (int) $row->actor_user_id);
        $this->assertSame('2001:0db8:85a3:0000:0000:8a2e:0370:7334', $row->ip_address);
    }

    private function createAdminUser(string $email): User
    {
        $user = new User([
            'full_name' => 'Audit Schema Admin',
            'email' => $email,
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()->where('code', RoleCode::Admin->value)->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }
}
