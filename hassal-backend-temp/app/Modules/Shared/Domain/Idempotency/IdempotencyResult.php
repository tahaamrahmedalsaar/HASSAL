<?php

namespace App\Modules\Shared\Domain\Idempotency;

/** Safe HTTP result metadata cached for a completed idempotent operation.
 * بيانات استجابة HTTP الآمنة التي تحفظ لعملية مكتملة قابلة لإعادة الطلب.
 */
final readonly class IdempotencyResult
{
    /** @param array<string, mixed> $responseJson */
    public function __construct(
        public IdempotencyStatus $status,
        public int $responseCode,
        public array $responseJson,
        public bool $replayed = false,
    ) {}
}
