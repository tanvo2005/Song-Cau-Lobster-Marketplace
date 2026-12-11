<?php

declare(strict_types=1);

return [
    'verification' => [
        'disk' => 'private',
        'max_files' => 5,
        'max_file_size_kb' => 5120,
        'rate_limit_max_attempts' => (int) env('VERIFICATION_UPLOAD_MAX_ATTEMPTS', 10),
        'rate_limit_decay_minutes' => (int) env('VERIFICATION_UPLOAD_DECAY_MINUTES', 15),
    ],
    'supply_images' => [
        'disk' => 'public',
        'max_files' => 8,
        'max_file_size_kb' => 5120,
        'rate_limit_max_attempts' => (int) env('SUPPLY_IMAGE_UPLOAD_MAX_ATTEMPTS', 30),
        'rate_limit_decay_minutes' => (int) env('SUPPLY_IMAGE_UPLOAD_DECAY_MINUTES', 10),
    ],
];
