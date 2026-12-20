<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SettlementStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminOrderDetailResource;
use App\Http\Resources\Admin\AdminOrderSummaryResource;
use App\Models\User;
use App\Services\Admin\AdminOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AdminOrderController extends Controller
{
    public function __construct(
        private readonly AdminOrderService $adminOrderService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_status' => ['nullable', 'string', Rule::in(OrderStatus::values())],
            'payment_status' => ['nullable', 'string', Rule::in(PaymentStatus::values())],
            'settlement_status' => ['nullable', 'string', Rule::in(SettlementStatus::values())],
            'code' => ['nullable', 'string', 'max:50'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $code = isset($validated['code']) ? trim((string) $validated['code']) : null;
        $paginator = $this->adminOrderService->listForAdmin([
            'order_status' => $validated['order_status'] ?? null,
            'payment_status' => $validated['payment_status'] ?? null,
            'settlement_status' => $validated['settlement_status'] ?? null,
            'code' => $code === '' ? null : $code,
            'date_from' => $validated['date_from'] ?? null,
            'date_to' => $validated['date_to'] ?? null,
            'per_page' => (int) ($validated['per_page'] ?? 20),
        ]);

        return response()->json([
            'data' => AdminOrderSummaryResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $order): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $found = $this->adminOrderService->getDetailForAdmin($admin, $order, $request->ip());

        return response()->json([
            'data' => (new AdminOrderDetailResource($found))->resolve($request),
        ]);
    }
}
