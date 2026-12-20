<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class AdminUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'id' => $user->id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status->value,
            'role' => $user->relationLoaded('role') && $user->role !== null ? [
                'id' => $user->role->id,
                'code' => $user->role->code,
                'name' => $user->role->name,
            ] : null,
            'last_login_at' => $user->last_login_at?->toISOString(),
            'locked_at' => $user->locked_at?->toISOString(),
            'locked_reason' => $user->locked_reason,
            'farm' => $user->relationLoaded('farm') && $user->farm !== null ? [
                'id' => $user->farm->id,
                'name' => $user->farm->name,
                'verification_status' => $user->farm->verification_status->value,
            ] : null,
            'trader_profile' => $user->relationLoaded('traderProfile') && $user->traderProfile !== null ? [
                'business_name' => $user->traderProfile->business_name,
            ] : null,
            'created_at' => $user->created_at?->toISOString(),
        ];
    }
}
