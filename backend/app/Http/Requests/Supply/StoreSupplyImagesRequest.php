<?php

declare(strict_types=1);

namespace App\Http\Requests\Supply;

use App\Data\Supply\UploadedSupplyImageData;
use App\Data\Supply\UploadSupplyImagesData;
use App\Models\SupplyListing;
use App\Models\User;
use finfo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

final class StoreSupplyImagesRequest extends FormRequest
{
    /**
     * @var array<string, array{extension: string, image_type: int}>
     */
    private const ALLOWED_IMAGE_MIMES = [
        'image/jpeg' => ['extension' => 'jpg', 'image_type' => IMAGETYPE_JPEG],
        'image/png' => ['extension' => 'png', 'image_type' => IMAGETYPE_PNG],
        'image/webp' => ['extension' => 'webp', 'image_type' => IMAGETYPE_WEBP],
    ];

    /**
     * @var array<int, array{mime: string, extension: string}>
     */
    private array $detectedFiles = [];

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

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxFiles = max(1, (int) config('uploads.supply_images.max_files', 8));
        $maxSizeKb = max(1, (int) config('uploads.supply_images.max_file_size_kb', 5120));

        return [
            'images' => ['required', 'array', 'min:1', 'max:'.$maxFiles],
            'images.*' => ['required', 'file', 'max:'.$maxSizeKb],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $images = $this->file('images');
            if (! is_array($images)) {
                return;
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);

            foreach (array_values($images) as $index => $file) {
                if ($validator->errors()->has('images.'.$index)) {
                    continue;
                }

                if (! $file->isValid()) {
                    $validator->errors()->add('images.'.$index, __('supply.invalid_image_file'));

                    continue;
                }

                $realPath = $file->getRealPath();
                if ($realPath === false) {
                    $validator->errors()->add('images.'.$index, __('supply.invalid_image_file'));

                    continue;
                }

                $detectedMime = $finfo->file($realPath);
                if (! is_string($detectedMime) || ! isset(self::ALLOWED_IMAGE_MIMES[$detectedMime])) {
                    $validator->errors()->add('images.'.$index, __('supply.invalid_image_file'));

                    continue;
                }

                $spec = self::ALLOWED_IMAGE_MIMES[$detectedMime];
                $imageInfo = @getimagesize($realPath);

                if (
                    $imageInfo === false
                    || $imageInfo[0] <= 0
                    || $imageInfo[1] <= 0
                    || $imageInfo[2] !== $spec['image_type']
                ) {
                    $validator->errors()->add('images.'.$index, __('supply.invalid_image_content'));

                    continue;
                }

                $this->detectedFiles[$index] = [
                    'mime' => $detectedMime,
                    'extension' => $spec['extension'],
                ];
            }
        });
    }

    public function toData(): UploadSupplyImagesData
    {
        $rawFiles = $this->file('images');
        $files = is_array($rawFiles) ? array_values($rawFiles) : [];

        $items = [];
        foreach ($files as $index => $file) {
            if (! isset($this->detectedFiles[$index])) {
                continue;
            }

            $detected = $this->detectedFiles[$index];
            $items[] = new UploadedSupplyImageData(
                file: $file,
                detectedMimeType: $detected['mime'],
                extension: $detected['extension'],
            );
        }

        return new UploadSupplyImagesData(images: $items);
    }
}
