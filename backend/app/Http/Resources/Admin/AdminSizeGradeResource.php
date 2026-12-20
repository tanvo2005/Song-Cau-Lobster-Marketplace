<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\SizeGrade;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SizeGrade
 */
final class AdminSizeGradeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'min_weight_g' => $this->min_weight_g,
            'max_weight_g' => $this->max_weight_g,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ];
    }
}
