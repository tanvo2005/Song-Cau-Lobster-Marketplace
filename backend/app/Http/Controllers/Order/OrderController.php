<?php

declare(strict_types=1);

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Resources\Order\OrderResource;
use App\Models\User;
use App\Services\Order\OrderService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
    ) {}

    public function store(StoreOrderRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $order = $this->orderService->createFromRfq(
            actor: $actor,
            rfqId: $request->rfqId(),
            ipAddress: $request->ip(),
        );

        return response()->json([
            'message' => (string) __('order.created'),
            'data' => (new OrderResource($order))->resolve($request),
        ], Response::HTTP_CREATED);
    }
}
