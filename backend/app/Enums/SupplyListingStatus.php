<?php

declare(strict_types=1);

namespace App\Enums;

enum SupplyListingStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Open = 'open';
    case SoldOut = 'sold_out';
    case Closed = 'closed';
    case Rejected = 'rejected';
    case Hidden = 'hidden';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::cases()
        );
    }

    public function isEditableByFarmer(): bool
    {
        return match ($this) {
            self::Draft, self::Rejected, self::Open, self::SoldOut => true,
            self::PendingReview, self::Closed, self::Hidden => false,
        };
    }

    public function requiresReReviewOnCoreChange(): bool
    {
        return $this === self::Open || $this === self::SoldOut;
    }

    public function allowsQuickQuantityUpdate(): bool
    {
        return match ($this) {
            self::Draft, self::Open, self::SoldOut => true,
            self::PendingReview, self::Rejected, self::Closed, self::Hidden => false,
        };
    }

    public function canSubmit(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }

    public function canClose(): bool
    {
        return match ($this) {
            self::Draft, self::Rejected, self::Open, self::SoldOut, self::Hidden => true,
            self::PendingReview, self::Closed => false,
        };
    }

    public function canDelete(): bool
    {
        return $this === self::Draft;
    }
}
