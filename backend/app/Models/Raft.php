<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RaftLocationVisibility;
use App\Enums\RaftStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property string $code
 * @property string|null $name
 * @property int $area_id
 * @property float|null $latitude
 * @property float|null $longitude
 * @property RaftLocationVisibility $location_visibility
 * @property RaftStatus $status
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Farm|null $farm
 * @property-read Area|null $area
 */
class Raft extends Model
{
    use SoftDeletes;

    // farm_id, status và location_visibility KHÔNG nằm trong fillable để chống leo quyền và khóa area_only.
    protected $fillable = [
        'code',
        'name',
        'area_id',
        'latitude',
        'longitude',
        'note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'farm_id' => 'integer',
            'area_id' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'location_visibility' => RaftLocationVisibility::class,
            'status' => RaftStatus::class,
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
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    /**
     * @return HasMany<SupplyListing, $this>
     */
    public function supplyListings(): HasMany
    {
        return $this->hasMany(SupplyListing::class, 'raft_id');
    }
}
