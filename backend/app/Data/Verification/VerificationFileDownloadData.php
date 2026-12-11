<?php

declare(strict_types=1);

namespace App\Data\Verification;

final readonly class VerificationFileDownloadData
{
    public function __construct(
        public string $disk,
        public string $storagePath,
        public string $downloadFileName,
        public string $mimeType,
    ) {}
}
