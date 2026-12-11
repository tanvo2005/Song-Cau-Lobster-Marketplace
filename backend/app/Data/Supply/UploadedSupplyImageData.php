<?php

declare(strict_types=1);

namespace App\Data\Supply;

use Illuminate\Http\UploadedFile;

final readonly class UploadedSupplyImageData
{
    public function __construct(
        public UploadedFile $file,
        public string $detectedMimeType,
        public string $extension,
    ) {}
}
