<?php

declare(strict_types=1);

namespace App\Data\Verification;

use App\Enums\VerificationDocumentType;
use Illuminate\Http\UploadedFile;

final readonly class UploadedVerificationDocumentData
{
    public function __construct(
        public UploadedFile $file,
        public VerificationDocumentType $docType,
        public string $detectedMimeType,
        public string $extension,
        public string $sanitizedOriginalName,
    ) {}
}
