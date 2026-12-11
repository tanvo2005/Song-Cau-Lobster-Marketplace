<?php

declare(strict_types=1);

namespace App\Services\Audit;

use InvalidArgumentException;

final class AuditMetadataSanitizer
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'access_token',
        'refresh_token',
        'plain_text_token',
        'authorization',
        'secret',
        'storage_path',
        'storage_disk',
    ];

    private const VISIBLE_PHONE_SUFFIX_LENGTH = 3;

    /**
     * @param  array<string, mixed>|null  $metadata
     * @return array<string, mixed>|null
     */
    public function sanitize(?array $metadata): ?array
    {
        if ($metadata === null) {
            return null;
        }

        $sanitized = $this->sanitizeArray($metadata);

        return $sanitized === [] ? null : $sanitized;
    }

    public function normalizeIp(?string $ipAddress): ?string
    {
        if ($ipAddress === null) {
            return null;
        }

        $trimmed = trim($ipAddress);

        if ($trimmed === '') {
            return null;
        }

        if (filter_var($trimmed, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException('Invalid IP address provided for audit log.');
        }

        return $trimmed;
    }

    /**
     * @param  array<mixed, mixed>  $values
     * @return array<mixed, mixed>
     */
    private function sanitizeArray(array $values): array
    {
        $result = [];

        foreach ($values as $key => $value) {
            if (is_string($key)) {
                $normalizedKey = strtolower($key);

                if (in_array($normalizedKey, self::SENSITIVE_KEYS, true)) {
                    continue;
                }

                if ($normalizedKey === 'phone') {
                    $result[$key] = is_string($value) ? $this->maskPhone($value) : $value;

                    continue;
                }
            }

            if (is_array($value)) {
                $nested = $this->sanitizeArray($value);
                if ($nested === []) {
                    continue;
                }

                $result[$key] = $nested;

                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }

    private function maskPhone(string $phone): string
    {
        $length = mb_strlen($phone);

        if ($length === 0) {
            return '';
        }

        if ($length <= self::VISIBLE_PHONE_SUFFIX_LENGTH) {
            return str_repeat('*', $length);
        }

        $maskedLength = $length - self::VISIBLE_PHONE_SUFFIX_LENGTH;

        return str_repeat('*', $maskedLength).mb_substr($phone, $maskedLength);
    }
}
