<?php

declare(strict_types=1);

return [
    'cache_key' => 'public:stats:v1',
    'cache_ttl_seconds' => (int) env('PUBLIC_STATS_CACHE_TTL_SECONDS', 300),
    'rate_limit_max_attempts' => (int) env('PUBLIC_STATS_RATE_LIMIT_MAX_ATTEMPTS', 120),
    'rate_limit_decay_minutes' => (int) env('PUBLIC_STATS_RATE_LIMIT_DECAY_MINUTES', 1),
];
