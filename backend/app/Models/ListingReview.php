<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ListingReviewAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Bản ghi lịch sử kiểm duyệt tin đăng bất biến (append-only, FR18, FR49).
 *
 * @property int $id
 * @property int $listing_id
 * @property int $admin_id
 * @property ListingReviewAction $action
 * @property string|null $reason
 * @property Carbon|null $created_at
 * @property-read SupplyListing|null $listing
 * @property-read User|null $admin
 */
class ListingReview extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'listing_id',
        'admin_id',
        'action',
        'reason',
        'created_at',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Listing reviews are immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Listing reviews are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'listing_id' => 'integer',
            'admin_id' => 'integer',
            'action' => ListingReviewAction::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SupplyListing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(SupplyListing::class, 'listing_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
