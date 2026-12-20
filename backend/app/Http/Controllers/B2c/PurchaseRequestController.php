<?php

declare(strict_types=1);

namespace App\Http\Controllers\B2c;

use App\Enums\PurchaseRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\B2c\PurchaseRequestResource;
use App\Models\User;
use App\Services\B2c\PurchaseRequestService;
use App\Support\DecimalQuantity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PurchaseRequestController extends Controller
{
    public function __construct(
        private readonly PurchaseRequestService $purchaseRequestService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(PurchaseRequestStatus::values())],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $paginator = $this->purchaseRequestService->listForUser($user, [
            'status' => $validated['status'] ?? null,
            'per_page' => (int) ($validated['per_page'] ?? 20),
        ]);

        return response()->json([
            'data' => PurchaseRequestResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'listing_id' => ['required', 'integer', 'min:1'],
            'quantity_kg' => [
                'required',
                'string',
                'regex:'.DecimalQuantity::FORMAT_REGEX,
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || ! DecimalQuantity::isGreaterThanZero(DecimalQuantity::normalize($value))) {
                        $fail('Số lượng dự kiến mua phải lớn hơn 0.');
                    }
                },
            ],
            'contact_name' => ['required', 'string', 'min:2', 'max:120'],
            'contact_phone' => ['required', 'string', 'regex:/^(?:0\d{9,10}|\+84\d{9,10})$/'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $note = isset($validated['note']) ? trim((string) $validated['note']) : null;
        /** @var User $customer */
        $customer = $request->user();
        $pr = $this->purchaseRequestService->create($customer, [
            'listing_id' => (int) $validated['listing_id'],
            'quantity_kg' => (string) $validated['quantity_kg'],
            'contact_name' => trim((string) $validated['contact_name']),
            'contact_phone' => trim((string) $validated['contact_phone']),
            'note' => $note === '' ? null : $note,
        ], $request->ip());

        return response()->json([
            'message' => __('b2c.created'),
            'data' => (new PurchaseRequestResource($pr))->resolve($request),
        ], 201);
    }

    public function show(Request $request, string $purchaseRequest): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pr = $this->purchaseRequestService->findForUserOrFail($user, $purchaseRequest);

        return response()->json([
            'data' => (new PurchaseRequestResource($pr))->resolve($request),
        ]);
    }

    public function cancel(Request $request, string $purchaseRequest): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->user();
        $pr = $this->purchaseRequestService->cancelByCustomer($customer, $purchaseRequest, $request->ip());

        return response()->json([
            'message' => __('b2c.cancelled'),
            'data' => (new PurchaseRequestResource($pr))->resolve($request),
        ]);
    }

    public function view(Request $request, string $purchaseRequest): JsonResponse
    {
        /** @var User $farmer */
        $farmer = $request->user();
        $pr = $this->purchaseRequestService->markViewedByFarmer($farmer, $purchaseRequest);

        return response()->json([
            'message' => __('b2c.viewed'),
            'data' => (new PurchaseRequestResource($pr))->resolve($request),
        ]);
    }

    public function respond(Request $request, string $purchaseRequest): JsonResponse
    {
        $validated = $request->validate([
            'response_note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        /** @var User $farmer */
        $farmer = $request->user();
        $pr = $this->purchaseRequestService->respondByFarmer(
            $farmer,
            $purchaseRequest,
            trim((string) $validated['response_note']),
            $request->ip(),
        );

        return response()->json([
            'message' => __('b2c.responded'),
            'data' => (new PurchaseRequestResource($pr))->resolve($request),
        ]);
    }

    public function close(Request $request, string $purchaseRequest): JsonResponse
    {
        $validated = $request->validate([
            'response_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $note = isset($validated['response_note']) ? trim((string) $validated['response_note']) : null;
        /** @var User $farmer */
        $farmer = $request->user();
        $pr = $this->purchaseRequestService->closeByFarmer(
            $farmer,
            $purchaseRequest,
            $note === '' ? null : $note,
            $request->ip(),
        );

        return response()->json([
            'message' => __('b2c.closed'),
            'data' => (new PurchaseRequestResource($pr))->resolve($request),
        ]);
    }
}
