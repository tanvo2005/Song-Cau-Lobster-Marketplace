<?php

namespace App\Models;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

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

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function traderProfile(): HasOne
    {
        return $this->hasOne(TraderProfile::class);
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
