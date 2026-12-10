<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Services\Catalog\CatalogService;
use Illuminate\Foundation\Http\FormRequest;

final class ListCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.CatalogService::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function perPage(): int
    {
        $perPage = $this->validated('per_page');

        return is_numeric($perPage) ? (int) $perPage : CatalogService::DEFAULT_PER_PAGE;
    }
}
