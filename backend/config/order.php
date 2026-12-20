<?php

declare(strict_types=1);

return [
    'read_rate_limit_max_attempts' => (int) env('ORDER_READ_MAX_ATTEMPTS', 120),
    'read_rate_limit_decay_minutes' => (int) env('ORDER_READ_DECAY_MINUTES', 1),
    'write_rate_limit_max_attempts' => (int) env('ORDER_WRITE_MAX_ATTEMPTS', 60),
    'write_rate_limit_decay_minutes' => (int) env('ORDER_WRITE_DECAY_MINUTES', 10),
];
