<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FarmVerificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $owner_user_id
 * @property string $name
 * @property string $representative_name
 * @property string $phone
 * @property string $address
 * @property int $area_id
 * @property string|null $description
 * @property FarmVerificationStatus $verification_status
 * @property Carbon|null $verified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User|null $owner
 * @property-read Area|null $area
 */
class Farm extends Model
{
    use SoftDeletes;

    // owner_user_id, verification_status và verified_at KHÔNG nằm trong fillable để chống leo quyền.
    protected $fillable = [
        'name',
        'representative_name',
        'phone',
        'address',
        'area_id',
        'description',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'owner_user_id' => 'integer',
            'area_id' => 'integer',
            'verification_status' => FarmVerificationStatus::class,
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    /**
     * @return HasMany<Raft, $this>
     */
    public function rafts(): HasMany
    {
        return $this->hasMany(Raft::class, 'farm_id');
    }

    /**
     * @return HasMany<VerificationRequest, $this>
     */
    public function verificationRequests(): HasMany
    {
        return $this->hasMany(VerificationRequest::class, 'farm_id');
    }

    /**
     * @return HasMany<SupplyListing, $this>
     */
    public function supplyListings(): HasMany
    {
        return $this->hasMany(SupplyListing::class, 'farm_id');
    }
}
