<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Bản ghi xác nhận hoặc báo bất đồng đối soát của từng bên theo revision_no (BR22, bất biến).
 *
 * @property int $id
 * @property int $settlement_id
 * @property int $revision_no
 * @property string $party
 * @property int $user_id
 * @property string $decision
 * @property string|null $note
 * @property Carbon|null $created_at
 */
final class SettlementConfirmation extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('SettlementConfirmation records are immutable and cannot be updated.');
        });

        self::deleting(static function (): never {
            throw new LogicException('SettlementConfirmation records are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision_no' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<OrderSettlement, $this>
     */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(OrderSettlement::class, 'settlement_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
