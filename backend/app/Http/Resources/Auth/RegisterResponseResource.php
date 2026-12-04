<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Data\Auth\RegisterUserResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RegisterResponseResource extends JsonResource
{
    private readonly RegisterUserResult $result;

    public function __construct(RegisterUserResult $resource)
    {
        $this->result = $resource;

        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'data' => [
                'user' => UserResource::make($this->result->user)->resolve($request),
                'token' => $this->result->plainTextToken,
                'token_type' => 'Bearer',
            ],
            'message' => __('auth.registered'),
        ];
    }
}
