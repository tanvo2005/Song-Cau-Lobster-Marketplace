<?php

declare(strict_types=1);

namespace App\Http\Resources\User;

use App\Enums\RoleCode;
use App\Http\Resources\Auth\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ProfileResource extends JsonResource
{
    public function __construct(
        User $resource,
        private readonly ?string $message = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $traderProfile = $user->hasRole(RoleCode::Trader)
            ? $user->traderProfile
            : null;

        $response = [
            'data' => [
                'user' => UserResource::make($user)->resolve($request),
                'trader_profile' => $traderProfile === null
                    ? null
                    : TraderProfileResource::make($traderProfile)->resolve($request),
            ],
        ];

        if ($this->message !== null) {
            $response['message'] = $this->message;
        }

        return $response;
    }
}
