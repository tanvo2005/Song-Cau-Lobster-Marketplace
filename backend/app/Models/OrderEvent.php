<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderEventDimension;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Sự kiện đơn hàng bất biến (FR41, BR26, NFR14).
 *
 * @property int $id
 * @property int $order_id
 * @property OrderEventDimension $dimension
 * @property string $event_type
 * @property string|null $from_status
 * @property string|null $to_status
 * @property int|null $actor_user_id
 * @property array<string, mixed>|null $payload
 * @property string|null $note
 * @property Carbon|null $created_at
 */
final class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('OrderEvent records are immutable and cannot be updated.');
        });

        self::deleting(static function (): never {
            throw new LogicException('OrderEvent records are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dimension' => OrderEventDimension::class,
            'payload' => 'array',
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
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
