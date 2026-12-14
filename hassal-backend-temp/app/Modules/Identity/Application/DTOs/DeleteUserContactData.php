<?php

namespace App\Modules\Identity\Application\DTOs;

/** Identifies a non-primary contact requested for deletion.
 * يحدد جهة اتصال غير أساسية مطلوب حذفها.
 */
final readonly class DeleteUserContactData
{
    public function __construct(public int $contactId) {}
}
