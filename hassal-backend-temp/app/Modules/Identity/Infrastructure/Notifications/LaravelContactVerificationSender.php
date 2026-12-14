<?php

namespace App\Modules\Identity\Infrastructure\Notifications;

use App\Modules\Identity\Domain\Contracts\ContactVerificationSender;
use App\Modules\Identity\Domain\Contracts\SmsGateway;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Models\UserContact;
use App\Modules\Identity\Infrastructure\Notifications\Notifications\VerifyContactNotification;
use Illuminate\Support\Facades\Notification;
use LogicException;

/** Routes Identity verification messages to Laravel Mail or an approved SMS transport.
 * يوجه رسائل تحقق Identity إلى بريد Laravel أو ناقل SMS معتمد.
 */
final class LaravelContactVerificationSender implements ContactVerificationSender
{
    public function __construct(private readonly ?SmsGateway $smsGateway = null) {}

    public function supports(UserContactType $type): bool
    {
        return match ($type) {
            UserContactType::Email => $this->hasSafeEmailTransport(),
            UserContactType::Phone => $this->smsGateway !== null,
        };
    }

    public function send(UserContact $contact, string $plainTextCode, AuthChallengePurpose $purpose): void
    {
        // Validate the stored destination and one-time code before handing them to a transport.
        // نتحقق من وجهة الاتصال المحفوظة والرمز قبل تمريرهما إلى أي ناقل.
        if (preg_match('/\A[0-9]{6}\z/D', $plainTextCode) !== 1) {
            throw new LogicException('The contact verification code has an invalid format.');
        }

        $notification = new VerifyContactNotification($plainTextCode, $purpose);

        match ($contact->type) {
            UserContactType::Email => $this->sendEmail($contact, $notification),
            UserContactType::Phone => $this->sendSms($contact, $notification),
        };
    }

    private function sendEmail(UserContact $contact, VerifyContactNotification $notification): void
    {
        if (filter_var($contact->value, FILTER_VALIDATE_EMAIL) === false) {
            throw new LogicException('The stored email contact is invalid.');
        }

        if (! $this->hasSafeEmailTransport()) {
            throw new LogicException('A non-logging email transport must be configured for Identity challenges.');
        }

        Notification::route('mail', $contact->value)->notify($notification);
    }

    private function hasSafeEmailTransport(): bool
    {
        // Inspect nested failover/round-robin transports so a fallback cannot silently log the OTP.
        // نفحص نواقل fallback وround-robin المتداخلة كي لا يسجل الناقل الاحتياطي رمز OTP دون انتباه.
        $mailers = (array) config('mail.mailers', []);
        $defaultMailer = (string) config('mail.default', '');
        if ($defaultMailer === '' || ! isset($mailers[$defaultMailer])) {
            return false;
        }

        $pending = [$defaultMailer];
        $visited = [];

        while ($pending !== []) {
            $mailerName = array_pop($pending);
            if ($mailerName === '' || isset($visited[$mailerName])) {
                continue;
            }

            $visited[$mailerName] = true;
            if (! isset($mailers[$mailerName])) {
                return false;
            }

            $mailer = (array) $mailers[$mailerName];
            $transport = (string) ($mailer['transport'] ?? $mailerName);
            $nestedMailers = (array) ($mailer['mailers'] ?? []);

            if (in_array($transport, ['log', 'array'], true)) {
                return false;
            }

            if (in_array($transport, ['failover', 'roundrobin'], true) && $nestedMailers === []) {
                return false;
            }

            foreach ($nestedMailers as $fallbackMailer) {
                $pending[] = (string) $fallbackMailer;
            }
        }

        return true;
    }

    private function sendSms(UserContact $contact, VerifyContactNotification $notification): void
    {
        // This product currently accepts Yemeni mobile contacts only; never infer or rewrite a country code here.
        // يقبل المنتج أرقام الجوال اليمنية فقط؛ ولا يخمن مفتاح الدولة أو يعيد كتابة الرقم هنا.
        if (preg_match('/\A\+967(?:70|71|72|73|77|78)[0-9]{7}\z/D', $contact->value) !== 1) {
            throw new LogicException('The stored Yemeni mobile contact is invalid.');
        }

        if ($this->smsGateway === null) {
            throw new LogicException('A Yemen-capable Identity SMS gateway has not been configured.');
        }

        $this->smsGateway->send($contact->value, $notification->smsBody());
    }
}
