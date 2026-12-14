<?php

namespace App\Modules\Identity\Infrastructure\Notifications\Notifications;

use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Presents a short-lived Identity challenge through approved delivery transports.
 * يعرض تحدي Identity قصير الصلاحية عبر قنوات الإرسال المعتمدة.
 */
final class VerifyContactNotification extends Notification
{
    public function __construct(
        private readonly string $plainTextCode,
        private readonly AuthChallengePurpose $purpose,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expiresInMinutes = (int) config('identity.challenge.expires_in_minutes', 10);
        [$subject, $arabicContext, $englishContext] = $this->copyForPurpose();

        return (new MailMessage)
            ->subject($subject)
            ->greeting('مرحباً بك في حصّال | Welcome to HASSAL')
            ->line($arabicContext)
            ->line('رمز التحقق / Verification code: '.$this->plainTextCode)
            ->line($englishContext)
            ->line("تنتهي صلاحية الرمز خلال {$expiresInMinutes} دقائق. لا تشاركه مع أحد.")
            ->line("This code expires in {$expiresInMinutes} minutes. Do not share it with anyone.")
            ->line('إذا لم تطلب هذا الإجراء، فتجاهل الرسالة. | If you did not request this, ignore this message.');
    }

    /**
     * Build a concise message for the configured SMS gateway.
     * ينشئ رسالة مختصرة لناقل SMS الذي سيُعتمد.
     */
    public function smsBody(): string
    {
        $expiresInMinutes = (int) config('identity.challenge.expires_in_minutes', 10);
        $purposeLabel = match ($this->purpose) {
            AuthChallengePurpose::VerifyContact => 'التحقق من الاتصال',
            AuthChallengePurpose::PasswordReset => 'استعادة كلمة المرور',
            AuthChallengePurpose::ChangeContact => 'تغيير الاتصال',
        };

        return "حصّال: {$purposeLabel} {$this->plainTextCode}. صالح {$expiresInMinutes} دقائق؛ لا تشاركه.";
    }

    /** @return array{string, string, string} */
    private function copyForPurpose(): array
    {
        return match ($this->purpose) {
            AuthChallengePurpose::VerifyContact => [
                'رمز التحقق من وسيلة الاتصال | HASSAL contact verification code',
                'استخدم الرمز التالي لإثبات ملكيتك لوسيلة الاتصال.',
                'Use the code below to verify that you own this contact method.',
            ],
            AuthChallengePurpose::PasswordReset => [
                'رمز استعادة كلمة المرور | HASSAL password reset code',
                'استخدم الرمز التالي لمتابعة استعادة كلمة المرور.',
                'Use the code below to continue resetting your password.',
            ],
            AuthChallengePurpose::ChangeContact => [
                'رمز تغيير وسيلة الاتصال | HASSAL contact change code',
                'استخدم الرمز التالي لإثبات ملكية وسيلة الاتصال الجديدة.',
                'Use the code below to verify the new contact method.',
            ],
        };
    }
}
