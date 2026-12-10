<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Data\Auth\AuthenticatedUserResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AuthenticatedUserResource extends JsonResource
{
    private readonly AuthenticatedUserResult $result;

    private readonly string $message;

    public function __construct(AuthenticatedUserResult $resource, string $message)
    {
        $this->result = $resource;
        $this->message = $message;

        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'data' => [
                'user' => UserResource::make($this->result->user)->resolve($request),
                'token' => $this->result->plainTextToken,
                'token_type' => 'Bearer',
            ],
            'message' => $this->message,
        ];
    }
}
