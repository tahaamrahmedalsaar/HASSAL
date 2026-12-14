<?php

namespace App\Modules\Identity\Application\DTOs;

/** Carries a contact id and challenge code for CHANGE_CONTACT verification.
 * ينقل معرّف جهة الاتصال ورمز التحدي للتحقق من تغييرها.
 */
final readonly class VerifyChangedContactData
{
    public function __construct(
        public int $contactId,
        public string $code,
    ) {}
}
