<?php

declare(strict_types=1);

namespace App\Data\Supply;

final readonly class UploadSupplyImagesData
{
    /**
     * @param  list<UploadedSupplyImageData>  $images
     */
    public function __construct(
        public array $images,
    ) {}
}
