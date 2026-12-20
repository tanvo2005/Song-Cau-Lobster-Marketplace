<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rfq;

use App\Http\Requests\Rfq\ListAdminRfqsRequest;
use App\Http\Resources\Rfq\AdminRfqDetailResource;
use App\Http\Resources\Rfq\AdminRfqSummaryResource;
use App\Models\User;
use App\Services\Rfq\AdminRfqService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use RuntimeException;

/**
 * Controller chỉ đọc cho Admin giám sát RFQ & báo giá (S4-A1, FR51, ADR-0006 §19).
 * Tuyệt đối không có bất kỳ endpoint ghi nào.
 */
final class AdminRfqController
{
    public function index(
        ListAdminRfqsRequest $request,
        AdminRfqService $adminRfqService,
    ): AnonymousResourceCollection {
        return AdminRfqSummaryResource::collection(
            $adminRfqService->listForAdmin($request->toFilter())
        );
    }

    public function show(
        Request $request,
        string $rfq,
        AdminRfqService $adminRfqService,
    ): AdminRfqDetailResource {
        $admin = $request->user();
        if (! $admin instanceof User) {
            throw new RuntimeException('Authenticated admin user is required.');
        }

        return new AdminRfqDetailResource(
            $adminRfqService->getDetailForAdmin($admin, $rfq, $request->ip())
        );
    }
}
