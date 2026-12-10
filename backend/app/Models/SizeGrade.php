<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int|null $min_weight_g
 * @property int|null $max_weight_g
 * @property int $sort_order
 * @property bool $is_active
 */
class SizeGrade extends Model
{
    protected $table = 'size_grades';

    public $timestamps = false;

    protected $fillable = [
        'code',
        'name',
        'min_weight_g',
        'max_weight_g',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_weight_g' => 'integer',
            'max_weight_g' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
