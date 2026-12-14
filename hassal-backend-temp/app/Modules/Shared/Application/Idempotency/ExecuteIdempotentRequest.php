<?php

namespace App\Modules\Shared\Application\Idempotency;

use App\Modules\Shared\Domain\Idempotency\IdempotencyKeyReuseException;
use App\Modules\Shared\Domain\Idempotency\IdempotencyResult;
use App\Modules\Shared\Domain\Idempotency\IdempotencyScope;
use App\Modules\Shared\Domain\Idempotency\IdempotencyStatus;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Reserves a scoped key, executes the side effect once, and stores only a safe replay response.
 * يحجز مفتاحاً ضمن نطاقه وينفذ الأثر مرة واحدة ويحفظ استجابة آمنة لإعادة الطلب.
 */
final class ExecuteIdempotentRequest
{
    /**
     * @param  array<string, mixed>  $canonicalPayload  Must include every semantic input, including secrets.
     * @param  Closure(): array{response_code: int, response_json: array<string, mixed>}  $operation
     */
    public function execute(
        IdempotencyScope $scope,
        int $scopeId,
        string $operationName,
        string $key,
        array $canonicalPayload,
        Closure $operation,
    ): IdempotencyResult {
        $scope->assertValidId($scopeId);
        $this->assertOperationName($operationName);
        $this->assertKey($key);

        $requestHash = $this->hashPayload($canonicalPayload);
        $existingResult = $this->reserveOrReplay($scope, $scopeId, $operationName, $key, $requestHash);

        if ($existingResult !== null) {
            return $existingResult;
        }

        try {
            return DB::transaction(function () use (
                $scope,
                $scopeId,
                $operationName,
                $key,
                $requestHash,
                $operation,
            ): IdempotencyResult {
                $record = $this->lockedRecord($scope, $scopeId, $operationName, $key);

                if (! hash_equals((string) $record->request_hash, $requestHash)) {
                    throw new IdempotencyKeyReuseException;
                }

                if ($record->status !== IdempotencyStatus::Processing->value) {
                    return $this->resultFromRecord($record, true);
                }

                $response = $operation();
                $this->assertSafeResponse($response);
                $status = $response['response_code'] >= 500
                    ? IdempotencyStatus::Failed
                    : IdempotencyStatus::Completed;

                DB::table('idempotency_keys')->where('id', $record->id)->update([
                    'status' => $status->value,
                    'response_code' => $response['response_code'],
                    'response_json' => json_encode($response['response_json'], JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);

                return new IdempotencyResult($status, $response['response_code'], $response['response_json']);
            }, 3);
        } catch (IdempotencyKeyReuseException $exception) {
            throw $exception;
        } catch (Throwable) {
            // Business writes roll back with the transaction; persist a generic failure without exception details.
            // تتراجع تغييرات العملية مع المعاملة؛ ونحفظ فشلاً عاماً دون تفاصيل الاستثناء.
            DB::table('idempotency_keys')
                ->where('scope_type', $scope->value)
                ->where('scope_id', $scopeId)
                ->where('operation', $operationName)
                ->where('key', $key)
                ->where('request_hash', $requestHash)
                ->where('status', IdempotencyStatus::Processing->value)
                ->update([
                    'status' => IdempotencyStatus::Failed->value,
                    'response_code' => 503,
                    'response_json' => json_encode([
                        'message' => 'The request could not be completed. Retry with a new idempotency key.',
                    ], JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);

            return new IdempotencyResult(
                IdempotencyStatus::Failed,
                503,
                ['message' => 'The request could not be completed. Retry with a new idempotency key.'],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $canonicalPayload
     *
     * @throws JsonException
     */
    private function hashPayload(array $canonicalPayload): string
    {
        $secret = (string) config('idempotency.hash_key');

        if ($secret === '') {
            throw new RuntimeException('IDEMPOTENCY_HASH_KEY must be configured to protect request fingerprints.');
        }

        return hash_hmac('sha256', json_encode($this->sortRecursively($canonicalPayload), JSON_THROW_ON_ERROR), $secret);
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function sortRecursively(array $value): array
    {
        foreach ($value as &$item) {
            if (is_array($item)) {
                $item = $this->sortRecursively($item);
            }
        }
        unset($item);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private function assertOperationName(string $operationName): void
    {
        if (preg_match('/\A[a-z][a-z0-9._-]{0,99}\z/D', $operationName) !== 1) {
            throw new RuntimeException('The idempotent operation name is invalid.');
        }
    }

    private function assertKey(string $key): void
    {
        if (strlen($key) < 16 || strlen($key) > 100 || preg_match('/\A[\x21-\x7E]+\z/D', $key) !== 1) {
            throw new RuntimeException('The idempotency key must contain 16 to 100 visible ASCII characters.');
        }
    }

    /**
     * @return IdempotencyResult|null Null means this call reserved a new key.
     */
    private function reserveOrReplay(
        IdempotencyScope $scope,
        int $scopeId,
        string $operationName,
        string $key,
        string $requestHash,
    ): ?IdempotencyResult {
        return DB::transaction(function () use ($scope, $scopeId, $operationName, $key, $requestHash): ?IdempotencyResult {
            $record = DB::table('idempotency_keys')
                ->where('scope_type', $scope->value)
                ->where('scope_id', $scopeId)
                ->where('operation', $operationName)
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            if ($record !== null && now()->greaterThanOrEqualTo($record->expires_at)) {
                DB::table('idempotency_keys')->where('id', $record->id)->delete();
                $record = null;
            }

            if ($record === null) {
                $inserted = DB::table('idempotency_keys')->insertOrIgnore([
                    'scope_type' => $scope->value,
                    'scope_id' => $scopeId,
                    'operation' => $operationName,
                    'key' => $key,
                    'request_hash' => $requestHash,
                    'status' => IdempotencyStatus::Processing->value,
                    'expires_at' => now()->addHours((int) config('idempotency.retention_hours', 24)),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($inserted === 1) {
                    return null;
                }

                $record = $this->lockedRecord($scope, $scopeId, $operationName, $key);
            }

            if (! hash_equals((string) $record->request_hash, $requestHash)) {
                throw new IdempotencyKeyReuseException;
            }

            if ($record->status === IdempotencyStatus::Processing->value) {
                return new IdempotencyResult(
                    IdempotencyStatus::Processing,
                    409,
                    ['message' => 'A request with this key is still processing. Retry the same request shortly.'],
                    true,
                );
            }

            return $this->resultFromRecord($record, true);
        }, 3);
    }

    private function lockedRecord(IdempotencyScope $scope, int $scopeId, string $operationName, string $key): object
    {
        $record = DB::table('idempotency_keys')
            ->where('scope_type', $scope->value)
            ->where('scope_id', $scopeId)
            ->where('operation', $operationName)
            ->where('key', $key)
            ->lockForUpdate()
            ->first();

        if ($record === null) {
            throw new RuntimeException('The idempotency reservation could not be read after creation.');
        }

        return $record;
    }

    private function resultFromRecord(object $record, bool $replayed): IdempotencyResult
    {
        return new IdempotencyResult(
            IdempotencyStatus::from($record->status),
            (int) $record->response_code,
            (array) json_decode((string) $record->response_json, true, flags: JSON_THROW_ON_ERROR),
            $replayed,
        );
    }

    /** @param array{response_code: int, response_json: array<string, mixed>} $response */
    private function assertSafeResponse(array $response): void
    {
        if (! isset($response['response_code'], $response['response_json'])
            || $response['response_code'] < 100
            || $response['response_code'] > 599
            || ! is_array($response['response_json'])) {
            throw new RuntimeException('An idempotent operation returned an invalid response envelope.');
        }

        array_walk_recursive($response['response_json'], function (mixed $value, int|string $key): void {
            if (is_string($key) && preg_match('/password|token|secret|otp|code|credential|authorization/i', $key) === 1) {
                throw new RuntimeException('Sensitive values cannot be stored in an idempotency response.');
            }
        });
    }
}
