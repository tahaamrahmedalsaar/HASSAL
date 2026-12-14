<?php

namespace App\Modules\Shared\Domain\Idempotency;

/** Lifecycle states persisted for an idempotent operation.
 * حالات دورة حياة العملية التي تحفظها آلية منع التكرار.
 */
enum IdempotencyStatus: string
{
    case Processing = 'PROCESSING';
    case Completed = 'COMPLETED';
    case Failed = 'FAILED';
}
