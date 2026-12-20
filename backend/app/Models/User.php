<?php

namespace App\Models;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property int $role_id
 * @property string $full_name
 * @property string $phone
 * @property string|null $email
 * @property string $password
 * @property UserStatus $status
 * @property Carbon|null $last_login_at
 * @property Carbon|null $locked_at
 * @property int|null $locked_by
 * @property string|null $locked_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Role|null $role
 * @property-read TraderProfile|null $traderProfile
 * @property-read Farm|null $farm
 */
class User extends Authenticatable
{
    use HasApiTokens, Notifiable, SoftDeletes;

    // role_id và status KHÔNG nằm trong fillable: không cho gán hàng loạt (chống leo quyền)
    protected $fillable = ['full_name', 'email', 'phone', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => UserStatus::class,
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return HasOne<TraderProfile, $this>
     */
    public function traderProfile(): HasOne
    {
        return $this->hasOne(TraderProfile::class);
    }

    /**
     * @return HasOne<Farm, $this>
     */
    public function farm(): HasOne
    {
        return $this->hasOne(Farm::class, 'owner_user_id');
    }

    public function hasRole(RoleCode ...$codes): bool
    {
        $current = $this->role?->code;

        return in_array($current, array_map(fn ($c) => $c->value, $codes), true);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }
}
