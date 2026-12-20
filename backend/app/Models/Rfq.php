<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property int $listing_id
 * @property int $buyer_id
 * @property int $seller_farm_id
 * @property int $species_id
 * @property int|null $size_grade_id
 * @property string $requested_quantity_kg
 * @property int|null $target_unit_price
 * @property Carbon|null $needed_by_date
 * @property Carbon|null $expires_at
 * @property string|null $note
 * @property RfqStatus $status
 * @property Carbon|null $sent_at
 * @property int|null $closed_by
 * @property string|null $close_reason
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SupplyListing|null $listing
 * @property-read User|null $buyer
 * @property-read Farm|null $sellerFarm
 * @property-read LobsterSpecies|null $species
 * @property-read SizeGrade|null $sizeGrade
 * @property-read Collection<int, Quotation> $quotations
 * @property-read Quotation|null $latestQuotation
 */
class Rfq extends Model
{
    // code, buyer_id, seller_farm_id, species_id, status, sent_at, expires_at,
    // closed_by, close_reason và closed_at do hệ thống quản lý, không cho mass-assign.
    protected $fillable = [
        'listing_id',
        'size_grade_id',
        'requested_quantity_kg',
        'target_unit_price',
        'needed_by_date',
        'note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'listing_id' => 'integer',
            'buyer_id' => 'integer',
            'seller_farm_id' => 'integer',
            'species_id' => 'integer',
            'size_grade_id' => 'integer',
            'requested_quantity_kg' => 'string',
            'target_unit_price' => 'integer',
            'needed_by_date' => 'date',
            'expires_at' => 'datetime',
            'status' => RfqStatus::class,
            'sent_at' => 'datetime',
            'closed_by' => 'integer',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SupplyListing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(SupplyListing::class, 'listing_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * @return BelongsTo<Farm, $this>
     */
    public function sellerFarm(): BelongsTo
    {
        return $this->belongsTo(Farm::class, 'seller_farm_id');
    }

    /**
     * @return BelongsTo<LobsterSpecies, $this>
     */
    public function species(): BelongsTo
    {
        return $this->belongsTo(LobsterSpecies::class, 'species_id');
    }

    /**
     * @return BelongsTo<SizeGrade, $this>
     */
    public function sizeGrade(): BelongsTo
    {
        return $this->belongsTo(SizeGrade::class, 'size_grade_id');
    }

    /**
     * @return HasMany<Quotation, $this>
     */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class, 'rfq_id')
            ->orderBy('version_no');
    }

    /**
     * @return HasOne<Quotation, $this>
     */
    public function latestQuotation(): HasOne
    {
        return $this->hasOne(Quotation::class, 'rfq_id')
            ->ofMany('version_no', 'max');
    }

    /**
     * @return HasOne<Order, $this>
     */
    public function order(): HasOne
    {
        return $this->hasOne(Order::class, 'rfq_id');
    }

    /**
     * Phía đã đóng yêu cầu (rejected/cancelled), suy ra từ closed_by để không lộ user id trong Resource.
     * Trả null nếu chưa đóng hoặc hệ thống đóng tự động (expired, closed_by = NULL).
     */
    public function resolveClosedBySide(): ?string
    {
        if ($this->closed_by === null) {
            return null;
        }

        return $this->closed_by === $this->buyer_id ? 'buyer' : 'seller';
    }

    /**
     * Mốc hạn phản hồi hiện hành (ADR-0006, Q-S4-11):
     * - sent: rfqs.expires_at
     * - quoted/responding: valid_until của báo giá còn hiệu lực (status = sent) mới nhất
     * - trạng thái kết thúc hoặc new: null
     */
    public function resolveDeadlineAt(): ?Carbon
    {
        if ($this->status === RfqStatus::Sent) {
            return $this->expires_at;
        }

        if ($this->status !== RfqStatus::Quoted && $this->status !== RfqStatus::Responding) {
            return null;
        }

        if ($this->relationLoaded('quotations')) {
            /** @var Quotation|null $active */
            $active = $this->quotations
                ->sortByDesc('version_no')
                ->first(static fn (Quotation $quotation): bool => $quotation->status === QuotationStatus::Sent);

            return $active?->valid_until;
        }

        if ($this->relationLoaded('latestQuotation')) {
            $latest = $this->latestQuotation;

            return $latest !== null && $latest->status === QuotationStatus::Sent
                ? $latest->valid_until
                : null;
        }

        return null;
    }

    /**
     * Xác định RFQ đã quá hạn thực tế hay chưa (kể cả khi scheduler chưa kịp quét — S4-05b, Q-S4-11).
     */
    public function isEffectivelyExpired(?Carbon $now = null): bool
    {
        if ($this->status === RfqStatus::Expired) {
            return true;
        }

        if (
            $this->status !== RfqStatus::Sent
            && $this->status !== RfqStatus::Quoted
            && $this->status !== RfqStatus::Responding
        ) {
            return false;
        }

        $deadline = $this->resolveDeadlineAt();
        if ($deadline === null) {
            return false;
        }

        return $deadline->lte($now ?? now());
    }

    /**
     * Trạng thái hiển thị cho giao diện: trả 'expired' khi quá hạn dù cron chưa quét (S4-05b).
     */
    public function resolveDisplayStatus(?Carbon $now = null): string
    {
        return $this->isEffectivelyExpired($now)
            ? RfqStatus::Expired->value
            : $this->status->value;
    }

    /**
     * Lượt phản hồi thực tế: trả null nếu RFQ đã quá hạn (Phương án A — S4-05b).
     */
    public function resolveEffectiveTurn(?Carbon $now = null): ?string
    {
        return $this->isEffectivelyExpired($now)
            ? null
            : $this->status->turn();
    }
}
