<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuotationSide;
use App\Enums\QuotationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Phiên bản báo giá / đề xuất điều chỉnh bất biến nội dung thương mại (BR12, BR13).
 * Chỉ cho phép cập nhật đúng 1 lần các cột vòng đời (status, responded_by, responded_at)
 * khi chuyển từ trạng thái sent sang trạng thái kết thúc; cấm sửa nội dung thương mại và cấm xóa.
 *
 * @property int $id
 * @property int $rfq_id
 * @property int $version_no
 * @property int $proposed_by
 * @property QuotationSide $proposer_side
 * @property int $unit_price
 * @property string $quantity_kg
 * @property string|null $delivery_terms
 * @property string|null $payment_terms
 * @property Carbon|null $delivery_date
 * @property string|null $note
 * @property Carbon|null $valid_until
 * @property QuotationStatus $status
 * @property int|null $responded_by
 * @property Carbon|null $responded_at
 * @property string|null $reject_reason
 * @property Carbon|null $created_at
 * @property-read Rfq|null $rfq
 * @property-read User|null $proposer
 * @property-read User|null $responder
 */
class Quotation extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    private const LIFECYCLE_MUTABLE_COLUMNS = [
        'status',
        'responded_by',
        'responded_at',
        'reject_reason',
    ];

    // Các trường định danh và vòng đời (rfq_id, version_no, proposed_by, proposer_side, valid_until,
    // status, responded_by, responded_at, accepted_rfq_id) do hệ thống quản lý, không cho mass-assign.
    protected $fillable = [
        'unit_price',
        'quantity_kg',
        'delivery_terms',
        'payment_terms',
        'delivery_date',
        'note',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $quotation): void {
            $dirtyKeys = array_keys($quotation->getDirty());
            $disallowed = array_diff($dirtyKeys, self::LIFECYCLE_MUTABLE_COLUMNS);
            if ($disallowed !== []) {
                throw new LogicException(
                    'Quotation commercial and identity fields are immutable and cannot be updated.'
                );
            }

            $originalStatus = $quotation->getRawOriginal('status');
            $originalStatusValue = $originalStatus instanceof QuotationStatus
                ? $originalStatus->value
                : (is_string($originalStatus) ? $originalStatus : null);

            if ($originalStatusValue !== QuotationStatus::Sent->value) {
                throw new LogicException(
                    'Terminal quotations cannot be updated again.'
                );
            }

            $newStatus = $quotation->status;
            if (! $newStatus->isTerminal()) {
                throw new LogicException(
                    'Quotation lifecycle update must transition from sent to a terminal status.'
                );
            }

            if (
                $quotation->isDirty('reject_reason')
                && $quotation->reject_reason !== null
                && $newStatus !== QuotationStatus::Rejected
            ) {
                throw new LogicException(
                    'Quotation reject_reason can only be set when transitioning to rejected.'
                );
            }
        });

        static::deleting(static function (): never {
            throw new LogicException('Quotations are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rfq_id' => 'integer',
            'version_no' => 'integer',
            'proposed_by' => 'integer',
            'proposer_side' => QuotationSide::class,
            'unit_price' => 'integer',
            'quantity_kg' => 'string',
            'delivery_date' => 'date',
            'valid_until' => 'datetime',
            'status' => QuotationStatus::class,
            'responded_by' => 'integer',
            'responded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Rfq, $this>
     */
    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }
}
