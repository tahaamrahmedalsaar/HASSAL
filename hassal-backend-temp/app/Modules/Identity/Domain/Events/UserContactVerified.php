<?php

namespace App\Modules\Identity\Domain\Events;

use App\Modules\Identity\Domain\Enums\UserContactType;

/**
 * Signals that a user's contact passed successful challenge verification.
 * يشير إلى نجاح التحقق من قناة اتصال مستخدم عبر تحدٍ صالح.
 */
final readonly class UserContactVerified
{
    public function __construct(
        public string $publicId,
        public UserContactType $contactType,
    ) {}
}
