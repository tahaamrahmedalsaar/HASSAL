<?php

namespace App\Modules\Identity\Application\DTOs;

/** Supplies the contact and source metadata required by the resend policy.
 * يمرر جهة الاتصال وبيانات المصدر اللازمة لسياسة إعادة الإرسال.
 */
final readonly class ResendAuthChallengeData
{
    public function __construct(public string $contact, public string $sourceAddress) {}
}
