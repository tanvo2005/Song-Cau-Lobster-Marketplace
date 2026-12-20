<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SettlementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property int $rfq_id
 * @property int $quotation_id
 * @property int $listing_id
 * @property int $buyer_id
 * @property int $seller_farm_id
 * @property int $seller_user_id
 * @property int $species_id
 * @property int|null $size_grade_id
 * @property string $agreed_quantity_kg
 * @property int $agreed_unit_price
 * @property string|null $delivery_terms
 * @property string|null $payment_terms
 * @property Carbon|null $expected_delivery_date
 * @property OrderStatus $order_status
 * @property PaymentStatus $payment_status
 * @property SettlementStatus $settlement_status
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $completed_at
 * @property int $row_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Order extends Model
{
    /**
     * Khóa toàn bộ trường hệ thống khỏi mass-assignment; mọi thay đổi đi qua Service.
     *
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'agreed_unit_price' => 'integer',
            'expected_delivery_date' => 'date',
            'order_status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'settlement_status' => SettlementStatus::class,
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
            'row_version' => 'integer',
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
     * @return BelongsTo<Quotation, $this>
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'quotation_id');
    }

    /**
     * @return BelongsTo<SupplyListing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(SupplyListing::class, 'listing_id')->withTrashed();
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
        return $this->belongsTo(Farm::class, 'seller_farm_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sellerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_user_id');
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
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return HasMany<OrderEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class, 'order_id')->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasOne<OrderSettlement, $this>
     */
    public function settlement(): HasOne
    {
        return $this->hasOne(OrderSettlement::class, 'order_id');
    }

    /**
     * @return HasMany<OrderPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class, 'order_id')->orderByDesc('created_at')->orderByDesc('id');
    }
}
