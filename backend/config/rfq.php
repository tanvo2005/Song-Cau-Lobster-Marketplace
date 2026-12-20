<?php

declare(strict_types=1);

return [
    'rfq_validity_days' => max(1, (int) env('RFQ_VALIDITY_DAYS', 7)),
    'quotation_validity_days' => max(1, (int) env('QUOTATION_VALIDITY_DAYS', 3)),
    'max_quotation_versions' => max(1, (int) env('RFQ_MAX_QUOTATION_VERSIONS', 10)),
    'create_rate_limit_max_attempts' => max(1, (int) env('RFQ_CREATE_MAX_ATTEMPTS', 30)),
    'create_rate_limit_decay_minutes' => max(1, (int) env('RFQ_CREATE_DECAY_MINUTES', 10)),
    'read_rate_limit_max_attempts' => max(1, (int) env('RFQ_READ_MAX_ATTEMPTS', 120)),
    'read_rate_limit_decay_minutes' => max(1, (int) env('RFQ_READ_DECAY_MINUTES', 1)),
    'negotiate_rate_limit_max_attempts' => max(1, (int) env('RFQ_NEGOTIATE_MAX_ATTEMPTS', 30)),
    'negotiate_rate_limit_decay_minutes' => max(1, (int) env('RFQ_NEGOTIATE_DECAY_MINUTES', 10)),
    'action_rate_limit_max_attempts' => max(1, (int) env('RFQ_ACTION_MAX_ATTEMPTS', 60)),
    'action_rate_limit_decay_minutes' => max(1, (int) env('RFQ_ACTION_DECAY_MINUTES', 10)),
    'deadlock_retry_attempts' => max(1, (int) env('DB_DEADLOCK_RETRY_ATTEMPTS', 3)),
    'expire_failure_alert_threshold' => max(1, (int) env('RFQ_EXPIRE_FAILURE_ALERT_THRESHOLD', 3)),
];
