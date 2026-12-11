<?php

declare(strict_types=1);

namespace App\Data\Verification;

final readonly class SubmitVerificationData
{
    /**
     * @param  list<UploadedVerificationDocumentData>  $documents
     */
    public function __construct(
        public array $documents,
        public ?string $ipAddress,
    ) {}
}
