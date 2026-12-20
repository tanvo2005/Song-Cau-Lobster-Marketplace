<?php

declare(strict_types=1);

namespace App\Services\Supply;

use App\Data\Supply\UpdatedSupplyImageResult;
use App\Data\Supply\UpdateSupplyImageData;
use App\Data\Supply\UploadedSupplyImagesResult;
use App\Data\Supply\UploadSupplyImagesData;
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\SupplyImage;
use App\Models\SupplyListing;
use App\Support\TransactionRunner;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class SupplyImageService
{
    public function __construct(
        private readonly TransactionRunner $transactionRunner,
    ) {}

    public function uploadImages(SupplyListing $listing, UploadSupplyImagesData $data): UploadedSupplyImagesResult
    {
        $disk = (string) config('uploads.supply_images.disk', 'public');
        $maxFiles = max(1, (int) config('uploads.supply_images.max_files', 8));
        /** @var list<string> $writtenPaths */
        $writtenPaths = [];

        try {
            return $this->transactionRunner->run(function () use ($listing, $data, $disk, $maxFiles, &$writtenPaths): UploadedSupplyImagesResult {
                $lockedListing = SupplyListing::query()
                    ->whereKey($listing->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedListing->status->isEditableByFarmer()) {
                    throw new BusinessConflictException(__('supply.not_editable'));
                }

                // S4-H (ADR-0006 §15): đã giữ khóa PK supply_listings làm mutex cho mọi thao tác ảnh của tin đăng;
                // đọc thường tránh supremum gap lock trên supply_images.
                $existingImages = SupplyImage::query()
                    ->where('listing_id', $lockedListing->id)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();

                $existingCount = $existingImages->count();
                if ($existingCount + count($data->images) > $maxFiles) {
                    throw ValidationException::withMessages([
                        'images' => [__('supply.max_images_exceeded', ['max' => $maxFiles])],
                    ]);
                }

                $maxSortOrder = $existingImages->max('sort_order');
                $nextSortOrder = is_numeric($maxSortOrder) ? ((int) $maxSortOrder + 1) : 0;
                $hasCover = $existingImages->contains(static fn (SupplyImage $img): bool => $img->is_cover);
                $now = now();

                /** @var list<SupplyImage> $created */
                $created = [];

                foreach ($data->images as $uploaded) {
                    $realPath = $uploaded->file->getRealPath();
                    $contents = $realPath !== false ? file_get_contents($realPath) : false;

                    if ($contents === false) {
                        throw new RuntimeException('Unable to read uploaded supply image file.');
                    }

                    $relativePath = sprintf(
                        'supply-images/%d/%s.%s',
                        $lockedListing->id,
                        Str::uuid()->toString(),
                        $uploaded->extension
                    );

                    $stored = Storage::disk($disk)->put($relativePath, $contents);
                    if (! $stored) {
                        throw new RuntimeException('Unable to store supply image on public disk.');
                    }

                    $writtenPaths[] = $relativePath;

                    $isCover = ! $hasCover;
                    $hasCover = true;

                    $image = new SupplyImage([
                        'sort_order' => $nextSortOrder,
                        'is_cover' => $isCover,
                    ]);
                    $image->listing_id = $lockedListing->id;
                    $image->url = $relativePath;
                    $image->cloudinary_public_id = null;
                    $image->created_at = $now;
                    $image->save();

                    $created[] = $image;
                    $nextSortOrder++;
                }

                if ($lockedListing->status->requiresReReviewOnCoreChange()) {
                    $lockedListing->status = SupplyListingStatus::PendingReview;
                    $lockedListing->save();
                }

                return new UploadedSupplyImagesResult(
                    images: $created,
                    totalImages: $existingCount + count($created),
                    listingStatus: $lockedListing->status,
                );
            }, 'supply_image.upload');
        } catch (Throwable $exception) {
            $this->cleanupWrittenFiles($disk, $writtenPaths);

            throw $exception;
        }
    }

    public function updateImage(
        SupplyListing $listing,
        SupplyImage $image,
        UpdateSupplyImageData $data,
    ): UpdatedSupplyImageResult {
        return $this->transactionRunner->run(function () use ($listing, $image, $data): UpdatedSupplyImageResult {
            $lockedListing = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedImage = SupplyImage::query()
                ->whereKey($image->id)
                ->where('listing_id', $lockedListing->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedImage instanceof SupplyImage) {
                throw new ResourceNotFoundException(__('validation.not_found'));
            }

            if (! $lockedListing->status->isEditableByFarmer()) {
                throw new BusinessConflictException(__('supply.not_editable'));
            }

            if ($lockedImage->is_cover && $data->isCover === false) {
                throw ValidationException::withMessages([
                    'is_cover' => [__('supply.cannot_unset_cover')],
                ]);
            }

            $changed = false;

            if ($data->isCover === true && ! $lockedImage->is_cover) {
                SupplyImage::query()
                    ->where('listing_id', $lockedListing->id)
                    ->where('id', '!=', $lockedImage->id)
                    ->where('is_cover', true)
                    ->update(['is_cover' => false]);

                $lockedImage->is_cover = true;
                $changed = true;
            }

            if ($data->sortOrder !== null && $lockedImage->sort_order !== $data->sortOrder) {
                $lockedImage->sort_order = $data->sortOrder;
                $changed = true;
            }

            if ($changed) {
                $lockedImage->save();

                if ($lockedListing->status->requiresReReviewOnCoreChange()) {
                    $lockedListing->status = SupplyListingStatus::PendingReview;
                    $lockedListing->save();
                }
            }

            return new UpdatedSupplyImageResult(
                image: $lockedImage,
                listingStatus: $lockedListing->status,
            );
        }, 'supply_image.update');
    }

    public function deleteImage(SupplyListing $listing, SupplyImage $image): void
    {
        $disk = (string) config('uploads.supply_images.disk', 'public');

        $pathToDelete = $this->transactionRunner->run(function () use ($listing, $image): string {
            $lockedListing = SupplyListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedImage = SupplyImage::query()
                ->whereKey($image->id)
                ->where('listing_id', $lockedListing->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedImage instanceof SupplyImage) {
                throw new ResourceNotFoundException(__('validation.not_found'));
            }

            if (! $lockedListing->status->isEditableByFarmer()) {
                throw new BusinessConflictException(__('supply.not_editable'));
            }

            $relativePath = $lockedImage->url;
            $wasCover = $lockedImage->is_cover;

            $lockedImage->delete();

            if ($wasCover) {
                // S4-H (ADR-0006 §15): đã giữ khóa PK supply_listings; tìm ID ảnh kế tiếp bằng đọc thường rồi khóa theo PK.
                $nextCoverId = SupplyImage::query()
                    ->where('listing_id', $lockedListing->id)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->value('id');

                if ($nextCoverId !== null) {
                    $nextCover = SupplyImage::query()
                        ->whereKey((int) $nextCoverId)
                        ->where('listing_id', $lockedListing->id)
                        ->lockForUpdate()
                        ->first();

                    if ($nextCover instanceof SupplyImage) {
                        $nextCover->is_cover = true;
                        $nextCover->save();
                    }
                }
            }

            if ($lockedListing->status->requiresReReviewOnCoreChange()) {
                $lockedListing->status = SupplyListingStatus::PendingReview;
                $lockedListing->save();
            }

            return $relativePath;
        }, 'supply_image.delete');

        // Chỉ xóa file vật lý trên disk public sau khi transaction DB đã commit thành công.
        if ($pathToDelete !== '') {
            Storage::disk($disk)->delete($pathToDelete);
        }
    }

    /**
     * @param  list<string>  $paths
     */
    private function cleanupWrittenFiles(string $disk, array $paths): void
    {
        if ($paths === []) {
            return;
        }

        Storage::disk($disk)->delete($paths);
    }
}
