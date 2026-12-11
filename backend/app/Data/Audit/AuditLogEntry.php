<?php

declare(strict_types=1);

namespace App\Data\Audit;

use App\Enums\AuditAction;
use App\Enums\AuditEntityType;

final readonly class AuditLogEntry
{
    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function __construct(
        public AuditAction $action,
        public AuditEntityType $entityType,
        public int $entityId,
        public ?int $actorUserId = null,
        public ?array $oldValues = null,
        public ?array $newValues = null,
        public ?string $ipAddress = null,
    ) {}
}
