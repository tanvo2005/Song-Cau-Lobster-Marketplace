<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SupplyListingStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property int|null $raft_id
 * @property int $species_id
 * @property int $size_grade_id
 * @property int $area_id
 * @property string $title
 * @property string|null $description
 * @property int|null $reference_price
 * @property string $expected_quantity_kg
 * @property string $available_quantity_kg
 * @property Carbon|null $expected_harvest_date
 * @property SupplyListingStatus $status
 * @property string|null $rejected_reason
 * @property Carbon|null $published_at
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Farm|null $farm
 * @property-read Raft|null $raft
 * @property-read LobsterSpecies|null $species
 * @property-read SizeGrade|null $sizeGrade
 * @property-read Area|null $area
 * @property-read Collection<int, SupplyImage> $images
 * @property-read Collection<int, ListingReview> $reviews
 */
class SupplyListing extends Model
{
    use SoftDeletes;

    // farm_id, area_id, status, rejected_reason, published_at và closed_at do hệ thống quản lý, không cho mass-assign.
    protected $fillable = [
        'raft_id',
        'species_id',
        'size_grade_id',
        'title',
        'description',
        'reference_price',
        'expected_quantity_kg',
        'available_quantity_kg',
        'expected_harvest_date',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'farm_id' => 'integer',
            'raft_id' => 'integer',
            'species_id' => 'integer',
            'size_grade_id' => 'integer',
            'area_id' => 'integer',
            'reference_price' => 'integer',
            'expected_quantity_kg' => 'string',
            'available_quantity_kg' => 'string',
            'expected_harvest_date' => 'date',
            'status' => SupplyListingStatus::class,
            'published_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Farm, $this>
     */
    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class, 'farm_id');
    }

    /**
     * @return BelongsTo<Raft, $this>
     */
    public function raft(): BelongsTo
    {
        return $this->belongsTo(Raft::class, 'raft_id');
    }

    /**
     * @return BelongsTo<LobsterSpecies, $this>
     */
    public function species(): BelongsTo
    {
        return $this->belongsTo(LobsterSpecies::class, 'species_id');
    }

    /**
     * @return BelongsTo<SizeGrade, $this>
     */
    public function sizeGrade(): BelongsTo
    {
        return $this->belongsTo(SizeGrade::class, 'size_grade_id');
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    /**
     * @return HasMany<SupplyImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(SupplyImage::class, 'listing_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * @return HasMany<ListingReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ListingReview::class, 'listing_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
