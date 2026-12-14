<?php

namespace App\Modules\Identity\Application\DTOs;

use App\Modules\Identity\Domain\Enums\UserContactType;

/**
 * Immutable result of contact type detection and normalization.
 * نتيجة غير قابلة للتغيير لتحديد نوع جهة الاتصال وتوحيد قيمتها.
 */
final readonly class NormalizedContact
{
    /**
     * @param UserContactType $type The supported contact channel.
     * @param string $value The canonical value safe to compare and persist.
     */
    public function __construct(
        public UserContactType $type,
        public string $value,
    ) {}
}
