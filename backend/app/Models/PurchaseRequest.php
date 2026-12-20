<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PurchaseRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Yêu cầu mua B2C từ khách hàng cá nhân (tách biệt hoàn toàn với RFQ B2B — BR25).
 *
 * @property int $id
 * @property string $code
 * @property int $customer_id
 * @property int $listing_id
 * @property int $seller_farm_id
 * @property string $quantity_kg
 * @property string $contact_name
 * @property string $contact_phone
 * @property string|null $note
 * @property PurchaseRequestStatus $status
 * @property string|null $response_note
 * @property int|null $responded_by
 * @property Carbon|null $responded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class PurchaseRequest extends Model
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
            'status' => PurchaseRequestStatus::class,
            'responded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * @return BelongsTo<SupplyListing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(SupplyListing::class, 'listing_id')->withTrashed();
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
    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }
}
