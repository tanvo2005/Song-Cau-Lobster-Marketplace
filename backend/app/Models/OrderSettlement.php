<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Kết quả cân thực tế & đối soát đơn hàng (1-1 với orders).
 * Cột final_amount do MySQL STORED GENERATED tự tính (BR17, AC13).
 *
 * @property int $id
 * @property int $order_id
 * @property string|null $actual_weight_kg
 * @property int|null $final_unit_price
 * @property int $adjustment_amount
 * @property string|null $adjustment_note
 * @property int|null $final_amount
 * @property Carbon|null $weighed_at
 * @property int|null $recorded_by
 * @property int $revision_no
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class OrderSettlement extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'final_unit_price' => 'integer',
            'adjustment_amount' => 'integer',
            'final_amount' => 'integer',
            'weighed_at' => 'datetime',
            'revision_no' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return HasMany<SettlementConfirmation, $this>
     */
    public function confirmations(): HasMany
    {
        return $this->hasMany(SettlementConfirmation::class, 'settlement_id')
            ->orderBy('revision_no')
            ->orderBy('id');
    }
}
