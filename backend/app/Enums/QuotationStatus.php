<?php

declare(strict_types=1);

namespace App\Enums;

enum QuotationStatus: string
{
    case Sent = 'sent';
    case Countered = 'countered';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';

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

    public function isTerminal(): bool
    {
        return $this !== self::Sent;
    }
}
