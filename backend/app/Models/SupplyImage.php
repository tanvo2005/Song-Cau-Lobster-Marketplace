<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $listing_id
 * @property string $url
 * @property string|null $cloudinary_public_id
 * @property int $sort_order
 * @property bool $is_cover
 * @property Carbon|null $created_at
 * @property-read SupplyListing|null $listing
 */
class SupplyImage extends Model
{
    public const UPDATED_AT = null;

    // listing_id, url và cloudinary_public_id do hệ thống quản lý, không cho mass-assign.
    protected $fillable = [
        'sort_order',
        'is_cover',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'listing_id' => 'integer',
            'sort_order' => 'integer',
            'is_cover' => 'boolean',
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
}
