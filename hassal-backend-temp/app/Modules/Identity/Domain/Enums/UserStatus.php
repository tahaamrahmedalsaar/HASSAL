<?php

namespace App\Modules\Identity\Domain\Enums;

/** Account lifecycle states shared by the application and persistence layer.
 * حالات دورة الحساب التي تتشاركها طبقة التطبيق والتخزين.
 */
enum UserStatus: string
{
    case PendingVerification = 'PENDING_VERIFICATION';
    case Active = 'ACTIVE';
    case Suspended = 'SUSPENDED';
    case Closed = 'CLOSED';
}
