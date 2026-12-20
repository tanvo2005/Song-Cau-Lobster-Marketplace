<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderStatus: string
{
    case PendingConfirmation = 'pending_confirmation';
    case Confirmed = 'confirmed';
    case InProgress = 'in_progress';
    case Delivered = 'delivered';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    public function isCancellable(): bool
    {
        return match ($this) {
            self::PendingConfirmation, self::Confirmed, self::InProgress => true,
            self::Delivered, self::Completed, self::Cancelled => false,
        };
    }

    public function allowsSettlementEdit(): bool
    {
        return match ($this) {
            self::InProgress, self::Delivered, self::Completed => true,
            self::PendingConfirmation, self::Confirmed, self::Cancelled => false,
        };
    }
}
