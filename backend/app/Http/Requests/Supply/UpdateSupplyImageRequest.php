<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\UpdateSupplyImageData;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\SupplyImage;
use App\Models\SupplyListing;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

final class UpdateSupplyImageRequest extends FormRequest
{
    private const MAX_SORT_ORDER = 32767;

    /**
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'is_cover',
        'sort_order',
    ];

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
        $listing = $this->route('listing');
        $image = $this->route('image');

        if (
            $listing instanceof SupplyListing
            && $image instanceof SupplyImage
            && $image->listing_id !== $listing->id
        ) {
            throw new ResourceNotFoundException(__('validation.not_found'));
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'is_cover' => ['sometimes', 'required', 'boolean'],
            'sort_order' => ['sometimes', 'required', 'integer', 'min:0', 'max:'.self::MAX_SORT_ORDER],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasEditableInput()) {
                $validator->errors()->add('image', __('supply.image_update_empty'));
            }
        });
    }

    public function toData(): UpdateSupplyImageData
    {
        $validated = $this->validated();

        return new UpdateSupplyImageData(
            isCover: array_key_exists('is_cover', $validated) ? $this->boolean('is_cover') : null,
            sortOrder: array_key_exists('sort_order', $validated) ? (int) $validated['sort_order'] : null,
        );
    }

    private function hasEditableInput(): bool
    {
        return array_intersect(array_keys($this->all()), self::EDITABLE_FIELDS) !== [];
    }
}
