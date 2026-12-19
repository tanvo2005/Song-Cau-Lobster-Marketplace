<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rfq;

use App\Http\Requests\Rfq\StoreInitialQuotationRequest;
use App\Http\Resources\Rfq\QuotationResource;
use App\Models\User;
use App\Services\Rfq\QuotationService;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class QuotationController
{
    public function store(
        StoreInitialQuotationRequest $request,
        string $rfq,
        QuotationService $quotationService,
    ): JsonResponse {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new RuntimeException('Authenticated user is required.');
        }

        $quotation = $quotationService->submitInitialQuotation(
            farmer: $user,
            rawRfqId: $rfq,
            data: $request->toData(),
            ipAddress: $request->ip(),
        );

        return (new QuotationResource($quotation))
            ->additional(['message' => __('rfq.quotation_created')])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
