<?php

declare(strict_types=1);

namespace App\Http\Resources\Catalog;

use App\Models\LobsterSpecies;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LobsterSpecies
 */
final class LobsterSpeciesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var LobsterSpecies $species */
        $species = $this->resource;

        return [
            'id' => $species->id,
            'code' => $species->code,
            'name' => $species->name,
            'scientific_name' => $species->scientific_name,
            'description' => $species->description,
            'sort_order' => $species->sort_order,
        ];
    }
}
