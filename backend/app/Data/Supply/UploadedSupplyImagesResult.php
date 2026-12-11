<?php

declare(strict_types=1);

namespace App\Data\Supply;

use App\Enums\SupplyListingStatus;
use App\Models\SupplyImage;

final readonly class UploadedSupplyImagesResult
{
    /**
     * @param  list<SupplyImage>  $images
     */
    public function __construct(
        public array $images,
        public int $totalImages,
        public SupplyListingStatus $listingStatus,
    ) {}
}
