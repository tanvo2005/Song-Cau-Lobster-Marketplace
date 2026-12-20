<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\Domain\ServiceTemporarilyUnavailableException;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;
use Throwable;

/**
 * Điều phối DB::transaction có thử lại khi gặp deadlock/lock-wait thoáng qua (S4-H, ADR-0006 Phương án D).
 *
 * - Chỉ thử lại với lỗi đồng thời thoáng qua của MySQL/InnoDB (SQLSTATE 40001 / 1213 deadlock, 1205 lock wait timeout).
 * - Ghi Log::warning cho mỗi lần thử lại (không chứa PII hay văn bản tự do).
 * - Khi kiệt số lần thử lại, ghi Log::error và ném ServiceTemporarilyUnavailableException (HTTP 503 JSON tiếng Việt).
 * - Mọi lỗi nghiệp vụ hoặc ràng buộc duy nhất (409/422/1062) được ném lại ngay ở lần thử đầu tiên.
 */
final class TransactionRunner
{
    private const MYSQL_DEADLOCK_CODE = 1213;

    private const MYSQL_LOCK_WAIT_TIMEOUT_CODE = 1205;

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function run(Closure $callback, string $operation, ?int $maxAttempts = null): mixed
    {
        $attempts = max(1, $maxAttempts ?? (int) config('rfq.deadlock_retry_attempts', 3));

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                return DB::transaction($callback, 1);
            } catch (Throwable $exception) {
                if (! $this->isRetryableConcurrencyException($exception)) {
                    throw $exception;
                }

                [$sqlState, $driverCode] = $this->extractSqlErrorInfo($exception);

                if ($attempt < $attempts) {
                    Log::warning('Transient database deadlock or lock contention detected; retrying transaction.', [
                        'operation' => $operation,
                        'attempt' => $attempt,
                        'max_attempts' => $attempts,
                        'sql_state' => $sqlState,
                        'driver_code' => $driverCode,
                    ]);

                    continue;
                }

                Log::error('Database transaction exhausted deadlock retries.', [
                    'operation' => $operation,
                    'attempts' => $attempts,
                    'sql_state' => $sqlState,
                    'driver_code' => $driverCode,
                ]);

                throw new ServiceTemporarilyUnavailableException(
                    (string) __('rfq.service_temporarily_unavailable'),
                    previous: $exception,
                );
            }
        }

        throw new ServiceTemporarilyUnavailableException((string) __('rfq.service_temporarily_unavailable'));
    }

    private function isRetryableConcurrencyException(Throwable $exception): bool
    {
        [$sqlState, $driverCode] = $this->extractSqlErrorInfo($exception);

        if ($sqlState === '40001') {
            return true;
        }

        if ($driverCode === self::MYSQL_DEADLOCK_CODE || $driverCode === self::MYSQL_LOCK_WAIT_TIMEOUT_CODE) {
            return true;
        }

        return false;
    }

    /**
     * @return array{0: string|null, 1: int|null}
     */
    private function extractSqlErrorInfo(Throwable $exception): array
    {
        $current = $exception;
        while ($current !== null) {
            if ($current instanceof QueryException || $current instanceof PDOException) {
                $errorInfo = $current->errorInfo ?? null;
                if (is_array($errorInfo)) {
                    $sqlState = isset($errorInfo[0]) ? (string) $errorInfo[0] : null;
                    $driverCode = isset($errorInfo[1]) && is_numeric($errorInfo[1]) ? (int) $errorInfo[1] : null;

                    return [$sqlState, $driverCode];
                }
            }

            $current = $current->getPrevious();
        }

        return [null, null];
    }
}
