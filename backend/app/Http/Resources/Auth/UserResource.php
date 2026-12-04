<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Enums\UserStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'status' => $this->status instanceof UserStatus
                ? $this->status->value
                : (string) $this->status,
            'role' => [
                'code' => $this->role->code,
                'name' => $this->role->name,
            ],
            'created_at' => $this->created_at,
        ];
    }
}
