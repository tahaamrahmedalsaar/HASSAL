<?php

namespace App\Modules\Shared\Domain\Idempotency;

use InvalidArgumentException;

/** Defines a shared idempotency namespace without a fixed foreign-key target.
 * يحدد نطاق منع تكرار مشتركاً دون ربطه بمفتاح أجنبي ثابت.
 */
enum IdempotencyScope: string
{
    case System = 'SYSTEM';
    case User = 'USER';
    case Organization = 'ORGANIZATION';

    public function assertValidId(int $scopeId): void
    {
        if (($this === self::System && $scopeId !== 0)
            || ($this !== self::System && $scopeId <= 0)) {
            throw new InvalidArgumentException('The scope identifier does not match its idempotency scope.');
        }
    }
}
