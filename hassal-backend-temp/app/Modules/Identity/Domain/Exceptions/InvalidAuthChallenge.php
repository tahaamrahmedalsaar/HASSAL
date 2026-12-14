<?php

namespace App\Modules\Identity\Domain\Exceptions;

use RuntimeException;

/**
 * Represents an auth challenge that cannot be consumed because it is missing or terminal.
 * يمثل تحدياً لم يعد قابلاً للاستهلاك لأنه مفقود أو منتهي أو مستنفد المحاولات.
 */
final class InvalidAuthChallenge extends RuntimeException
{
    public static function missing(): self
    {
        return new self('The authentication challenge is missing or no longer usable.');
    }

    public static function expired(): self
    {
        return new self('The authentication challenge has expired.');
    }

    public static function exhausted(): self
    {
        return new self('The authentication challenge has exhausted its attempts.');
    }
}
