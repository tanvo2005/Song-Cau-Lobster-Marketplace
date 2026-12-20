<?php

declare(strict_types=1);

namespace App\Enums;

enum SettlementStatus: string
{
    case NotStarted = 'not_started';
    case PendingConfirmation = 'pending_confirmation';
    case Confirmed = 'confirmed';
    case Disputed = 'disputed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
