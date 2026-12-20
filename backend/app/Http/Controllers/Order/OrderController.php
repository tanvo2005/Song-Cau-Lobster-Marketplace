<?php

declare(strict_types=1);

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\CancelOrderRequest;
use App\Http\Requests\Order\ListOrdersRequest;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Resources\Order\OrderEventResource;
use App\Http\Resources\Order\OrderResource;
use App\Models\User;
use App\Services\Order\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
    ) {}

    public function index(ListOrdersRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $paginator = $this->orderService->listForUser($actor, $request->filters());

        return response()->json([
            'data' => OrderResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = $this->orderService->findForUserOrFail($actor, $order);

        return response()->json([
            'data' => (new OrderResource($found))->resolve($request),
        ]);
    }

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

    public function confirm(Request $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->orderService->confirmOrder($actor, $order, $request->ip());

        return response()->json([
            'message' => (string) __('order.confirmed'),
            'data' => (new OrderResource($updated))->resolve($request),
        ]);
    }

    public function start(Request $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->orderService->startOrder($actor, $order, $request->ip());

        return response()->json([
            'message' => (string) __('order.started'),
            'data' => (new OrderResource($updated))->resolve($request),
        ]);
    }

    public function deliver(Request $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->orderService->deliverOrder($actor, $order, $request->ip());

        return response()->json([
            'message' => (string) __('order.delivered'),
            'data' => (new OrderResource($updated))->resolve($request),
        ]);
    }

    public function complete(Request $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->orderService->completeOrder($actor, $order, $request->ip());

        return response()->json([
            'message' => (string) __('order.completed'),
            'data' => (new OrderResource($updated))->resolve($request),
        ]);
    }

    public function cancel(CancelOrderRequest $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->orderService->cancelOrder($actor, $order, $request->reason(), $request->ip());

        return response()->json([
            'message' => (string) __('order.cancelled'),
            'data' => (new OrderResource($updated))->resolve($request),
        ]);
    }

    public function events(Request $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $rawDim = $request->query('dimension');
        $dimension = is_string($rawDim) && trim($rawDim) !== '' ? trim($rawDim) : null;

        $events = $this->orderService->listEvents($actor, $order, $dimension);

        return response()->json([
            'data' => OrderEventResource::collection($events)->resolve($request),
        ]);
    }
}
