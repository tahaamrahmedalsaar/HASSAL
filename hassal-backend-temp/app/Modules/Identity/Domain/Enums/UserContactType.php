<?php

namespace App\Modules\Identity\Domain\Enums;

/** Supported user contact channel types.
 * أنواع قنوات الاتصال المدعومة للمستخدم.
 */
enum UserContactType: string
{
    case Phone = 'PHONE';
    case Email = 'EMAIL';
}
