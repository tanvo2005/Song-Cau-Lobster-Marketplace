<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AreaLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $code
 * @property string $name
 * @property AreaLevel $level
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int $sort_order
 * @property bool $is_active
 */
class Area extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'parent_id',
        'code',
        'name',
        'level',
        'latitude',
        'longitude',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'level' => AreaLevel::class,
            'latitude' => 'float',
            'longitude' => 'float',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
