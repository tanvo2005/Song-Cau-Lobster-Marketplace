<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Data\Audit\AuditLogEntry;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class AuditLogServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_full_audit_log_entry_for_user_actor_with_ipv4(): void
    {
        $this->assertAuditClassesExist();

        $admin = $this->createUser(RoleCode::Admin, 'audit-admin@example.test');
        $service = app(AuditLogService::class);

        $log = $service->record(new AuditLogEntry(
            action: AuditAction::FarmVerificationApprove,
            entityType: AuditEntityType::VerificationRequest,
            entityId: 42,
            actorUserId: $admin->id,
            oldValues: ['status' => 'pending'],
            newValues: ['status' => 'approved', 'review_note' => 'Hồ sơ đầy đủ'],
            ipAddress: '  192.168.1.25  ',
        ));

        $this->assertInstanceOf(AuditLog::class, $log);
        $this->assertSame($admin->id, $log->actor_user_id);
        $this->assertSame('farm.verification.approve', $log->action);
        $this->assertSame('verification_request', $log->entity_type);
        $this->assertSame(42, $log->entity_id);
        $this->assertSame(['status' => 'pending'], $log->old_values);
        $this->assertSame(['status' => 'approved', 'review_note' => 'Hồ sơ đầy đủ'], $log->new_values);
        $this->assertSame('192.168.1.25', $log->ip_address);
        $this->assertNotNull($log->created_at);
        $this->assertSame($admin->id, $log->actor?->id);
    }

    public function test_records_system_action_with_null_actor_and_blank_ip_normalized_to_null(): void
    {
        $this->assertAuditClassesExist();

        $service = app(AuditLogService::class);

        $log = $service->record(new AuditLogEntry(
            action: AuditAction::ListingReturnedToPendingReview,
            entityType: AuditEntityType::SupplyListing,
            entityId: 105,
            actorUserId: null,
            oldValues: null,
            newValues: null,
            ipAddress: '   ',
        ));

        $this->assertNull($log->actor_user_id);
        $this->assertSame('listing.returned_to_pending_review', $log->action);
        $this->assertSame('supply_listing', $log->entity_type);
        $this->assertSame(105, $log->entity_id);
        $this->assertNull($log->old_values);
        $this->assertNull($log->new_values);
        $this->assertNull($log->ip_address);
        $this->assertNotNull($log->created_at);
    }

    #[DataProvider('validIpv6Provider')]
    public function test_records_trimmed_valid_ipv6_addresses(string $inputIp, string $expectedIp): void
    {
        $this->assertAuditClassesExist();

        $service = app(AuditLogService::class);

        $log = $service->record(new AuditLogEntry(
            action: AuditAction::FarmVerificationDocumentView,
            entityType: AuditEntityType::VerificationDocument,
            entityId: 9,
            actorUserId: null,
            ipAddress: $inputIp,
        ));

        $this->assertSame($expectedIp, $log->ip_address);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function validIpv6Provider(): array
    {
        return [
            'loopback ipv6' => ['  ::1  ', '::1'],
            'full ipv6' => ['  2001:0db8:85a3:0000:0000:8a2e:0370:7334  ', '2001:0db8:85a3:0000:0000:8a2e:0370:7334'],
        ];
    }

    #[DataProvider('invalidIpProvider')]
    public function test_rejects_invalid_ip_address_without_truncating_or_saving(string $invalidIp): void
    {
        $this->assertAuditClassesExist();

        $service = app(AuditLogService::class);

        try {
            $service->record(new AuditLogEntry(
                action: AuditAction::ListingHide,
                entityType: AuditEntityType::SupplyListing,
                entityId: 12,
                actorUserId: null,
                ipAddress: $invalidIp,
            ));
            self::fail('Expected InvalidArgumentException for invalid IP address.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, DB::table('audit_logs')->count());
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidIpProvider(): array
    {
        return [
            'plain text' => ['not-an-ip-address'],
            'out of range ipv4' => ['999.999.999.999'],
            'over 45 chars invalid string' => [str_repeat('a', 60)],
        ];
    }

    public function test_recursively_strips_sensitive_keys_case_insensitively_and_preserves_valid_data(): void
    {
        $this->assertAuditClassesExist();

        $service = app(AuditLogService::class);

        $log = $service->record(new AuditLogEntry(
            action: AuditAction::FarmVerificationSubmit,
            entityType: AuditEntityType::VerificationRequest,
            entityId: 15,
            oldValues: [
                'status' => 'unsubmitted',
                'password' => 'Secret123',
                'PASSWORD_CONFIRMATION' => 'Secret123',
                'Token' => 'raw-token',
                'access_token' => 'access-123',
                'Refresh_Token' => 'refresh-123',
                'plain_text_token' => '1|plain',
                'AUTHORIZATION' => 'Bearer abc',
                'secret' => 'top-secret',
                'storage_path' => 'verification/1/1/uuid.pdf',
                'Storage_Disk' => 'private',
            ],
            newValues: [
                'status' => 'pending',
                'documents' => [
                    [
                        'doc_type' => 'id_card',
                        'size_bytes' => 204800,
                        'storage_path' => 'verification/1/1/secret.jpg',
                        'STORAGE_DISK' => 'private',
                        'nested' => [
                            'token' => 'nested-token',
                            'label' => 'CCCD mặt trước',
                        ],
                    ],
                ],
            ],
        ));

        $this->assertSame(['status' => 'unsubmitted'], $log->old_values);
        $this->assertSame([
            'status' => 'pending',
            'documents' => [
                [
                    'doc_type' => 'id_card',
                    'size_bytes' => 204800,
                    'nested' => [
                        'label' => 'CCCD mặt trước',
                    ],
                ],
            ],
        ], $log->new_values);
    }

    public function test_masks_phone_preserving_last_three_digits_recursively(): void
    {
        $this->assertAuditClassesExist();

        $service = app(AuditLogService::class);

        $log = $service->record(new AuditLogEntry(
            action: AuditAction::FarmUpdatedAfterVerified,
            entityType: AuditEntityType::Farm,
            entityId: 3,
            oldValues: [
                'name' => 'Hộ nuôi Cũ',
                'phone' => '0905123456',
            ],
            newValues: [
                'name' => 'Hộ nuôi Mới',
                'PHONE' => '+84905987654',
                'contact' => [
                    'phone' => '0912000789',
                    'short_test' => [
                        'phone' => '123',
                    ],
                    'empty_test' => [
                        'phone' => null,
                    ],
                ],
            ],
        ));

        $this->assertSame([
            'name' => 'Hộ nuôi Cũ',
            'phone' => '*******456',
        ], $log->old_values);

        $this->assertSame([
            'name' => 'Hộ nuôi Mới',
            'PHONE' => '*********654',
            'contact' => [
                'phone' => '*******789',
                'short_test' => [
                    'phone' => '***',
                ],
                'empty_test' => [
                    'phone' => null,
                ],
            ],
        ], $log->new_values);

        $rawRow = DB::table('audit_logs')->where('id', $log->id)->first();
        $this->assertNotNull($rawRow);
        $this->assertStringNotContainsString('0905123456', (string) $rawRow->old_values);
        $this->assertStringNotContainsString('84905987654', (string) $rawRow->new_values);
        $this->assertStringNotContainsString('0912000789', (string) $rawRow->new_values);
    }

    public function test_stores_null_when_metadata_becomes_empty_after_sanitization(): void
    {
        $this->assertAuditClassesExist();

        $service = app(AuditLogService::class);

        $log = $service->record(new AuditLogEntry(
            action: AuditAction::FarmVerificationDocumentView,
            entityType: AuditEntityType::VerificationDocument,
            entityId: 8,
            oldValues: [
                'password' => 'Secret123',
                'token' => 'abc',
            ],
            newValues: [
                'nested' => [
                    'storage_path' => 'verification/1/1/file.pdf',
                    'storage_disk' => 'private',
                ],
            ],
        ));

        $rawRow = DB::table('audit_logs')->where('id', $log->id)->first();

        $this->assertNotNull($rawRow);
        $this->assertNull($rawRow->old_values);
        $this->assertNull($rawRow->new_values);
        $this->assertNull($log->old_values);
        $this->assertNull($log->new_values);
    }

    public function test_audit_log_model_is_immutable_and_rejects_update_and_delete(): void
    {
        $this->assertAuditClassesExist();

        $service = app(AuditLogService::class);

        $log = $service->record(new AuditLogEntry(
            action: AuditAction::ListingApprove,
            entityType: AuditEntityType::SupplyListing,
            entityId: 55,
            newValues: ['status' => 'open'],
        ));

        try {
            $log->action = 'tampered.action';
            $log->save();
            self::fail('Expected LogicException when updating an immutable AuditLog.');
        } catch (LogicException) {
            $this->assertSame('listing.approve', DB::table('audit_logs')->where('id', $log->id)->value('action'));
        }

        try {
            $log->delete();
            self::fail('Expected LogicException when deleting an immutable AuditLog.');
        } catch (LogicException) {
            $this->assertSame(1, DB::table('audit_logs')->where('id', $log->id)->count());
        }
    }

    public function test_audit_log_rolls_back_when_surrounding_transaction_fails(): void
    {
        $this->assertAuditClassesExist();

        $service = app(AuditLogService::class);

        try {
            DB::transaction(static function () use ($service): void {
                $service->record(new AuditLogEntry(
                    action: AuditAction::RaftDeactivated,
                    entityType: AuditEntityType::Raft,
                    entityId: 21,
                    oldValues: ['status' => 'active'],
                    newValues: ['status' => 'inactive'],
                ));

                throw new RuntimeException('Simulated business failure');
            });
            self::fail('Expected RuntimeException to abort transaction.');
        } catch (RuntimeException) {
            $this->assertSame(0, DB::table('audit_logs')->count());
        }
    }

    private function assertAuditClassesExist(): void
    {
        $this->assertTrue(enum_exists(AuditAction::class));
        $this->assertTrue(enum_exists(AuditEntityType::class));
        $this->assertTrue(class_exists(AuditLogEntry::class));
        $this->assertTrue(class_exists(AuditLog::class));
        $this->assertTrue(class_exists(AuditLogService::class));
    }

    private function createUser(RoleCode $roleCode, string $email): User
    {
        $user = new User([
            'full_name' => 'Audit Test '.$roleCode->value,
            'email' => $email,
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()->where('code', $roleCode->value)->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }
}
