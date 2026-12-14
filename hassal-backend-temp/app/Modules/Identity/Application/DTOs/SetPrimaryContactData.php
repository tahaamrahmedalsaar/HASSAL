<?php

namespace App\Modules\Identity\Application\DTOs;

/** Identifies the verified contact a user selects as primary.
 * يحدد جهة الاتصال الموثقة التي اختارها المستخدم كقناة أساسية.
 */
final readonly class SetPrimaryContactData
{
    public function __construct(public int $contactId) {}
}
