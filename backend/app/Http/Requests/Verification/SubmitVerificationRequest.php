<?php

declare(strict_types=1);

namespace App\Http\Requests\Verification;

use App\Data\Verification\SubmitVerificationData;
use App\Data\Verification\UploadedVerificationDocumentData;
use App\Enums\VerificationDocumentType;
use App\Services\Verification\VerificationService;
use finfo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class SubmitVerificationRequest extends FormRequest
{
    private const ALLOWED_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    /**
     * @var array<int, array{mime: string, extension: string}>
     */
    private array $detectedFiles = [];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxFiles = max(1, (int) config('uploads.verification.max_files', 5));
        $maxSizeKb = max(1, (int) config('uploads.verification.max_file_size_kb', 5120));

        return [
            'documents' => ['required', 'array', 'min:1', 'max:'.$maxFiles],
            'documents.*' => ['required', 'file', 'max:'.$maxSizeKb],
            'doc_types' => ['required', 'array', 'min:1', 'max:'.$maxFiles],
            'doc_types.*' => ['required', 'string', Rule::in(VerificationDocumentType::values())],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $documents = $this->file('documents');
            $docTypes = $this->input('doc_types');

            if (! is_array($documents) || ! is_array($docTypes)) {
                return;
            }

            if (count($documents) !== count($docTypes)) {
                $validator->errors()->add('doc_types', __('verification.doc_types_count_mismatch'));

                return;
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);

            foreach (array_values($documents) as $index => $file) {
                if ($validator->errors()->has('documents.'.$index)) {
                    continue;
                }

                if (! $file->isValid()) {
                    $validator->errors()->add('documents.'.$index, __('verification.invalid_file_type'));

                    continue;
                }

                $realPath = $file->getRealPath();
                if ($realPath === false) {
                    $validator->errors()->add('documents.'.$index, __('verification.invalid_file_type'));

                    continue;
                }

                $detectedMime = $finfo->file($realPath);
                if (! is_string($detectedMime) || ! isset(self::ALLOWED_MIME_EXTENSIONS[$detectedMime])) {
                    $validator->errors()->add('documents.'.$index, __('verification.invalid_file_type'));

                    continue;
                }

                if ($detectedMime === 'application/pdf') {
                    $header = file_get_contents($realPath, false, null, 0, 5);
                    if (! is_string($header) || ! str_starts_with($header, '%PDF-')) {
                        $validator->errors()->add('documents.'.$index, __('verification.invalid_pdf_content'));

                        continue;
                    }
                } else {
                    $imageInfo = @getimagesize($realPath);
                    $expectedType = $detectedMime === 'image/jpeg' ? IMAGETYPE_JPEG : IMAGETYPE_PNG;

                    if ($imageInfo === false || $imageInfo[2] !== $expectedType) {
                        $validator->errors()->add('documents.'.$index, __('verification.invalid_image_content'));

                        continue;
                    }
                }

                $this->detectedFiles[$index] = [
                    'mime' => $detectedMime,
                    'extension' => self::ALLOWED_MIME_EXTENSIONS[$detectedMime],
                ];
            }
        });
    }

    public function toData(): SubmitVerificationData
    {
        $rawFiles = $this->file('documents');
        $rawDocTypes = $this->validated('doc_types');

        $files = is_array($rawFiles) ? array_values($rawFiles) : [];
        $docTypes = is_array($rawDocTypes) ? array_values($rawDocTypes) : [];

        $items = [];
        foreach ($files as $index => $file) {
            if (! isset($this->detectedFiles[$index])) {
                continue;
            }

            $detected = $this->detectedFiles[$index];
            $docTypeValue = isset($docTypes[$index]) ? (string) $docTypes[$index] : VerificationDocumentType::Other->value;

            $items[] = new UploadedVerificationDocumentData(
                file: $file,
                docType: VerificationDocumentType::from($docTypeValue),
                detectedMimeType: $detected['mime'],
                extension: $detected['extension'],
                sanitizedOriginalName: VerificationService::sanitizeOriginalName(
                    $file->getClientOriginalName(),
                    $detected['extension']
                ),
            );
        }

        return new SubmitVerificationData(
            documents: $items,
            ipAddress: $this->ip(),
        );
    }
}
