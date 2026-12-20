<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rfq;

use App\Http\Requests\Rfq\CancelRfqRequest;
use App\Http\Requests\Rfq\ListRfqsRequest;
use App\Http\Requests\Rfq\RejectRfqOrQuotationRequest;
use App\Http\Requests\Rfq\StoreRfqRequest;
use App\Http\Resources\Rfq\RfqDetailResource;
use App\Http\Resources\Rfq\RfqPartnerContactResource;
use App\Http\Resources\Rfq\RfqResource;
use App\Http\Resources\Rfq\RfqSummaryResource;
use App\Models\Rfq;
use App\Models\User;
use App\Services\Rfq\RfqService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class RfqController
{
    public function index(ListRfqsRequest $request, RfqService $rfqService): AnonymousResourceCollection
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new RuntimeException('Authenticated user is required.');
        }

        Gate::forUser($user)->authorize('viewAny', Rfq::class);

        return RfqSummaryResource::collection(
            $rfqService->listForUser($user, $request->toFilter())
        );
    }

    public function show(Request $request, string $rfq, RfqService $rfqService): RfqDetailResource
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new RuntimeException('Authenticated user is required.');
        }

        Gate::forUser($user)->authorize('viewAny', Rfq::class);

        $found = $rfqService->findForUserOrFail($user, $rfq);

        Gate::forUser($user)->authorize('view', $found);

        return new RfqDetailResource($found);
    }

    public function contact(Request $request, string $rfq, RfqService $rfqService): RfqPartnerContactResource
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new RuntimeException('Authenticated user is required.');
        }

        Gate::forUser($user)->authorize('viewAny', Rfq::class);

        $found = $rfqService->viewPartnerContact($user, $rfq, $request->ip());

        Gate::forUser($user)->authorize('view', $found);

        return new RfqPartnerContactResource($found);
    }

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

    public function reject(
        RejectRfqOrQuotationRequest $request,
        string $rfq,
        RfqService $rfqService,
    ): JsonResponse {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new RuntimeException('Authenticated user is required.');
        }

        $rejected = $rfqService->rejectRfq(
            farmer: $user,
            rawRfqId: $rfq,
            reason: $request->trimmedReason(),
            ipAddress: $request->ip(),
        );

        return (new RfqDetailResource($rejected))
            ->additional(['message' => __('rfq.rejected')])
            ->response();
    }

    public function cancel(
        CancelRfqRequest $request,
        string $rfq,
        RfqService $rfqService,
    ): JsonResponse {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new RuntimeException('Authenticated user is required.');
        }

        $cancelled = $rfqService->cancelRfq(
            buyer: $user,
            rawRfqId: $rfq,
            reason: $request->trimmedReason(),
            ipAddress: $request->ip(),
        );

        return (new RfqDetailResource($cancelled))
            ->additional(['message' => __('rfq.cancelled')])
            ->response();
    }
}
