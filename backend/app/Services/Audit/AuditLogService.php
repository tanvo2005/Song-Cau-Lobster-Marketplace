<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Data\Audit\AuditLogEntry;
use App\Models\AuditLog;

final class AuditLogService
{
    public function __construct(
        private readonly AuditMetadataSanitizer $sanitizer,
    ) {}

    public function record(AuditLogEntry $entry): AuditLog
    {
        $ipAddress = $this->sanitizer->normalizeIp($entry->ipAddress);
        $oldValues = $this->sanitizer->sanitize($entry->oldValues);
        $newValues = $this->sanitizer->sanitize($entry->newValues);

        return AuditLog::query()->create([
            'actor_user_id' => $entry->actorUserId,
            'action' => $entry->action->value,
            'entity_type' => $entry->entityType->value,
            'entity_id' => $entry->entityId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $ipAddress,
            'created_at' => now(),
        ]);
    }
}
