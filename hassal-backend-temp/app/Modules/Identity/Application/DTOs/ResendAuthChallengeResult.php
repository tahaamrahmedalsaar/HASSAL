<?php

namespace App\Modules\Identity\Application\DTOs;

/** Represents a generic resend outcome and a safe client retry delay.
 * يحمل نتيجة إعادة إرسال عامة ومدة انتظار آمنة للعميل.
 */
final readonly class ResendAuthChallengeResult
{
    public function __construct(
        public bool $accepted,
        public ?int $retryAfterSeconds = null,
    ) {}
}
