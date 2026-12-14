<?php

namespace App\Modules\Shared\Domain\Idempotency;

use RuntimeException;

/** Raised when a client reuses one key for a different canonical request.
 * يُرفع عند إعادة استخدام المفتاح نفسه لطلب معياري مختلف.
 */
final class IdempotencyKeyReuseException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The idempotency key was already used for a different request.');
    }
}
