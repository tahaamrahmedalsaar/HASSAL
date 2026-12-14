<?php

namespace App\Modules\Identity\Application\DTOs;

/** Carries the contact identity and replacement value for a verified owner.
 * ينقل معرّف جهة الاتصال وقيمتها البديلة لمستخدم ثبت ملكية حسابه.
 */
final readonly class ChangeUserContactData
{
    public function __construct(
        public int $contactId,
        public string $value,
    ) {}
}
