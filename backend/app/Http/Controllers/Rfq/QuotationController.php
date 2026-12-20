<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rfq;

use App\Http\Requests\Rfq\RejectRfqOrQuotationRequest;
use App\Http\Requests\Rfq\StoreInitialQuotationRequest;
use App\Http\Resources\Rfq\QuotationResource;
use App\Http\Resources\Rfq\RfqDetailResource;
use App\Models\User;
use App\Services\Rfq\QuotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

    public function counter(
        StoreInitialQuotationRequest $request,
        string $quotation,
        QuotationService $quotationService,
    ): JsonResponse {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new RuntimeException('Authenticated user is required.');
        }

        $countered = $quotationService->counterQuotation(
            user: $user,
            rawQuotationId: $quotation,
            data: $request->toData(),
            ipAddress: $request->ip(),
        );

        return (new QuotationResource($countered))
            ->additional(['message' => __('rfq.quotation_countered')])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function reject(
        RejectRfqOrQuotationRequest $request,
        string $quotation,
        QuotationService $quotationService,
    ): JsonResponse {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new RuntimeException('Authenticated user is required.');
        }

        $rfq = $quotationService->rejectQuotation(
            user: $user,
            rawQuotationId: $quotation,
            reason: $request->trimmedReason(),
            ipAddress: $request->ip(),
        );

        return (new RfqDetailResource($rfq))
            ->additional(['message' => __('rfq.quotation_rejected')])
            ->response();
    }

    public function confirm(
        Request $request,
        string $quotation,
        QuotationService $quotationService,
    ): JsonResponse {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new RuntimeException('Authenticated user is required.');
        }

        $rfq = $quotationService->confirmQuotation(
            user: $user,
            rawQuotationId: $quotation,
            ipAddress: $request->ip(),
        );

        return (new RfqDetailResource($rfq))
            ->additional(['message' => __('rfq.quotation_confirmed')])
            ->response();
    }
}
