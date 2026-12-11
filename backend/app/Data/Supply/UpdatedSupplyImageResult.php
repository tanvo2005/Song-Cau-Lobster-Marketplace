<?php

declare(strict_types=1);

namespace App\Data\Supply;

use App\Enums\SupplyListingStatus;
use App\Models\SupplyImage;

final readonly class UpdatedSupplyImageResult
{
    public function __construct(
        public SupplyImage $image,
        public SupplyListingStatus $listingStatus,
    ) {}
}
