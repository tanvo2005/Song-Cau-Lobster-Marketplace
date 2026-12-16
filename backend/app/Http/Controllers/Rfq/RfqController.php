<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rfq;

use App\Http\Requests\Rfq\StoreRfqRequest;
use App\Http\Resources\Rfq\RfqResource;
use App\Models\User;
use App\Services\Rfq\RfqService;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class RfqController
{
    public function store(StoreRfqRequest $request, RfqService $rfqService): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new RuntimeException('Authenticated user is required.');
        }

        $rfq = $rfqService->createRfq($user, $request->toData(), $request->ip());

        return (new RfqResource($rfq))
            ->additional(['message' => __('rfq.created')])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
