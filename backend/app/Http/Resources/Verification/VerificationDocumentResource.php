<?php

declare(strict_types=1);

namespace App\Http\Resources\Verification;

use App\Models\VerificationDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource metadata tài liệu xác minh (tuyệt đối không lộ storage_path và storage_disk).
 *
 * @mixin VerificationDocument
 */
final class VerificationDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var VerificationDocument $document */
        $document = $this->resource;

        return [
            'id' => $document->id,
            'doc_type' => $document->doc_type->value,
            'original_name' => $document->original_name,
            'mime_type' => $document->mime_type,
            'size_bytes' => $document->size_bytes,
            'download_url' => '/api/v1/verification-documents/'.$document->id.'/download',
            'created_at' => $document->created_at,
        ];
    }
}
