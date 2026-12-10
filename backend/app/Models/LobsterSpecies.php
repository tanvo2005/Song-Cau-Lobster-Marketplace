<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $scientific_name
 * @property string|null $description
 * @property int $sort_order
 * @property bool $is_active
 */
class LobsterSpecies extends Model
{
    protected $table = 'lobster_species';

    public $timestamps = false;

    protected $fillable = [
        'code',
        'name',
        'scientific_name',
        'description',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
