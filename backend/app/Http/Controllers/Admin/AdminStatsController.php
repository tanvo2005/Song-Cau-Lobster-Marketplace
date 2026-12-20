<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminStatsService;
use Illuminate\Http\JsonResponse;

final class AdminStatsController extends Controller
{
    public function __construct(
        private readonly AdminStatsService $adminStatsService,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json([
            'data' => $this->adminStatsService->getStats(),
        ]);
    }
}
