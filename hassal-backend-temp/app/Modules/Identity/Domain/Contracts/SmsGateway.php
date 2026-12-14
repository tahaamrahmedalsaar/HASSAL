<?php

namespace App\Modules\Identity\Domain\Contracts;

/** Provider-neutral transport for Identity SMS messages.
 * ناقل رسائل SMS مستقل عن مزود محدد لوحدة Identity.
 */
interface SmsGateway
{
    /**
     * Deliver a message to a normalized Yemeni E.164 mobile number.
     * يرسل رسالة إلى رقم جوال يمني موحد بصيغة E.164.
     *
     * Implementations must not log message bodies, OTP values, or credentials.
     * يجب ألا تسجل التطبيقات المنفذة محتوى الرسالة أو رموز OTP أو بيانات الاعتماد.
     */
    public function send(string $phoneE164, string $message): void;
}
