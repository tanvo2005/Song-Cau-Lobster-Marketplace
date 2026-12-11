<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\ReopenSupplyListingData;
use App\Models\SupplyListing;
use App\Models\User;
use App\Support\DecimalQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ReopenSupplyListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $listing = $this->route('listing');

        if (! $user instanceof User || ! $listing instanceof SupplyListing) {
            return false;
        }

        $listing->loadMissing('farm');

        return Gate::forUser($user)->allows('update', $listing);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->exists('available_quantity_kg')) {
            return;
        }

        $raw = $this->input('available_quantity_kg');
        if (is_string($raw)) {
            $trimmed = trim($raw);
            $this->merge(['available_quantity_kg' => $trimmed === '' ? null : $trimmed]);
        } elseif (is_int($raw)) {
            $this->merge(['available_quantity_kg' => (string) $raw]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'available_quantity_kg' => ['sometimes', 'nullable', 'string', 'regex:'.DecimalQuantity::FORMAT_REGEX],
        ];
    }

    public function toData(): ReopenSupplyListingData
    {
        $validated = $this->validated();

        return new ReopenSupplyListingData(
            availableQuantityKg: isset($validated['available_quantity_kg'])
                ? DecimalQuantity::normalize((string) $validated['available_quantity_kg'])
                : null,
        );
    }
}
