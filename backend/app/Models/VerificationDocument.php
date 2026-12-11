<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VerificationDocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $request_id
 * @property VerificationDocumentType $doc_type
 * @property string $storage_disk
 * @property string $storage_path
 * @property string|null $original_name
 * @property string|null $mime_type
 * @property int|null $size_bytes
 * @property Carbon|null $created_at
 * @property-read VerificationRequest|null $request
 */
class VerificationDocument extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'request_id',
        'doc_type',
        'storage_disk',
        'storage_path',
        'original_name',
        'mime_type',
        'size_bytes',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request_id' => 'integer',
            'doc_type' => VerificationDocumentType::class,
            'size_bytes' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<VerificationRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(VerificationRequest::class, 'request_id');
    }
}
