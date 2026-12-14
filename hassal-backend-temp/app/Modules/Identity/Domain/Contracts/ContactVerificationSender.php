<?php

namespace App\Modules\Identity\Domain\Contracts;

use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Models\UserContact;

/**
 * Delivery boundary for one-time contact challenges.
 * حد فاصل إرسال تحديات الاتصال ذات الاستخدام الواحد.
 */
interface ContactVerificationSender
{
    /** Report whether the current environment has a safe transport for this channel.
     * يحدد ما إذا كانت البيئة الحالية تملك ناقلاً آمناً لقناة الاتصال المطلوبة.
     */
    public function supports(UserContactType $type): bool;

    public function send(UserContact $contact, string $plainTextCode, AuthChallengePurpose $purpose): void;
}
