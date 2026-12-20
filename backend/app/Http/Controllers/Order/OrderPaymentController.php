<?php

declare(strict_types=1);

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\DisputeOrderPaymentRequest;
use App\Http\Requests\Order\StoreOrderPaymentRequest;
use App\Http\Resources\Order\OrderPaymentResource;
use App\Models\User;
use App\Services\Order\OrderPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class OrderPaymentController extends Controller
{
    public function __construct(
        private readonly OrderPaymentService $paymentService,
    ) {}

    public function index(Request $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $this->paymentService->listPayments($actor, $order);

        return response()->json([
            'data' => OrderPaymentResource::collection($result['payments'])->resolve($request),
            'summary' => $result['summary'],
        ]);
    }

    public function store(StoreOrderPaymentRequest $request, string $order): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $payment = $this->paymentService->declarePayment(
            actor: $actor,
            rawOrderId: $order,
            data: $request->payload(),
            ipAddress: $request->ip(),
        );

        return response()->json([
            'message' => (string) __('order.payment_declared'),
            'data' => (new OrderPaymentResource($payment))->resolve($request),
        ], Response::HTTP_CREATED);
    }

    public function confirm(Request $request, string $order, string $payment): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->paymentService->confirmPayment($actor, $order, $payment, $request->ip());

        return response()->json([
            'message' => (string) __('order.payment_confirmed'),
            'data' => (new OrderPaymentResource($updated))->resolve($request),
        ]);
    }

    public function dispute(DisputeOrderPaymentRequest $request, string $order, string $payment): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->paymentService->disputePayment($actor, $order, $payment, $request->note(), $request->ip());

        return response()->json([
            'message' => (string) __('order.payment_disputed'),
            'data' => (new OrderPaymentResource($updated))->resolve($request),
        ]);
    }
}
