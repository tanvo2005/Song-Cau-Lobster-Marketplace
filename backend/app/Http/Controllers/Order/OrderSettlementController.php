<?php

declare(strict_types=1);

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\UpsertOrderSettlementRequest;
use App\Http\Resources\Order\OrderSettlementResource;
use App\Models\User;
use App\Services\Order\OrderSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OrderSettlementController extends Controller
{
    public function __construct(
        private readonly OrderSettlementService $settlementService,
    ) {}

    public function show(Request $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $settlement = $this->settlementService->getSettlement($actor, $order);

        return response()->json([
            'data' => $settlement !== null ? (new OrderSettlementResource($settlement))->resolve($request) : null,
        ]);
    }

    public function upsert(UpsertOrderSettlementRequest $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $settlement = $this->settlementService->recordSettlement(
            actor: $actor,
            rawOrderId: $order,
            data: $request->payload(),
            ipAddress: $request->ip(),
        );

        return response()->json([
            'message' => (string) __('order.settlement_recorded'),
            'data' => (new OrderSettlementResource($settlement))->resolve($request),
        ]);
    }
}
