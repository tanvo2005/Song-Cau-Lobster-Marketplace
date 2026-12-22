<?php

declare(strict_types=1);

namespace App\Http\Controllers\Stats;

use App\Http\Controllers\Controller;
use App\Http\Resources\Stats\PublicStatsResource;
use App\Services\Stats\PublicStatsService;

final class PublicStatsController extends Controller
{
    public function __construct(
        private readonly PublicStatsService $publicStatsService,
    ) {}

    public function __invoke(): PublicStatsResource
    {
        return new PublicStatsResource($this->publicStatsService->getStats());
    }
}
