<?php

declare(strict_types=1);

namespace App\Enums;

enum ListingReviewAction: string
{
    case Approve = 'approve';
    case Reject = 'reject';
    case Hide = 'hide';
    case Unhide = 'unhide';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $action): string => $action->value,
            self::cases()
        );
    }
}
