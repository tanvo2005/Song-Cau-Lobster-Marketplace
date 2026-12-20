<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OfflinePaymentMethod;
use App\Enums\OrderPaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Khai báo thanh toán ngoại tuyến (BR18, BR19, BR27). Không lưu số thẻ / số tài khoản.
 *
 * @property int $id
 * @property int $order_id
 * @property int $declared_by
 * @property OfflinePaymentMethod $method
 * @property int $amount
 * @property Carbon|null $paid_at
 * @property string|null $note
 * @property OrderPaymentStatus $status
 * @property int|null $confirmed_by
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $created_at
 */
final class OrderPayment extends Model
{
    public const UPDATED_AT = null;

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
            'method' => OfflinePaymentMethod::class,
            'amount' => 'integer',
            'paid_at' => 'datetime',
            'status' => OrderPaymentStatus::class,
            'confirmed_at' => 'datetime',
            'created_at' => 'datetime',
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
    public function declarer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'declared_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
