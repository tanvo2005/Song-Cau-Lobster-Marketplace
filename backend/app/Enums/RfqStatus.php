<?php

declare(strict_types=1);

namespace App\Enums;

enum RfqStatus: string
{
    case New = 'new';
    case Sent = 'sent';
    case Responding = 'responding';
    case Quoted = 'quoted';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::cases(),
        );
    }

    /**
     * Tập trạng thái RFQ đang hoạt động (chặn trùng theo ADR-0006, Q-S4-1).
     * Phải giữ đồng bộ với cột sinh rfqs.active_buyer_listing_key.
     *
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [
            self::Sent->value,
            self::Responding->value,
            self::Quoted->value,
        ];
    }

    /**
     * Bên đang tới lượt phản hồi theo bảng trạng thái Sprint 4 (Mục 4.1 SPRINT4_PLAN).
     */
    public function turn(): ?string
    {
        return match ($this) {
            self::Sent, self::Responding => 'seller',
            self::Quoted => 'buyer',
            default => null,
        };
    }
}
