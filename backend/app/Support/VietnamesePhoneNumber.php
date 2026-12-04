<?php

declare(strict_types=1);

namespace App\Support;

final class VietnamesePhoneNumber
{
    private const VALIDATION_PATTERN = '/^(?:0\d{9,10}|\+84\d{9,10})$/';

    public static function normalize(string $phone): ?string
    {
        return preg_replace('/[\s.-]+/u', '', $phone);
    }

    public static function validationRule(): string
    {
        return 'regex:'.self::VALIDATION_PATTERN;
    }
}
