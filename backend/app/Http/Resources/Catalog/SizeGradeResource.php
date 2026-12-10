<?php

declare(strict_types=1);

namespace App\Http\Resources\Catalog;

use App\Models\SizeGrade;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SizeGrade
 */
final class SizeGradeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SizeGrade $sizeGrade */
        $sizeGrade = $this->resource;

        return [
            'id' => $sizeGrade->id,
            'code' => $sizeGrade->code,
            'name' => $sizeGrade->name,
            'min_weight_g' => $sizeGrade->min_weight_g,
            'max_weight_g' => $sizeGrade->max_weight_g,
            'sort_order' => $sizeGrade->sort_order,
        ];
    }
}
