<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\ResendAuthChallengeData;
use App\Modules\Identity\Application\DTOs\ResendAuthChallengeResult;
use App\Modules\Identity\Application\Services\AuthChallengeService;
use App\Modules\Identity\Application\Services\ContactNormalizer;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserContact;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use RuntimeException;

/** Applies enumeration-safe throttling and issues a replacement verification challenge.
 * يطبق حدوداً آمنة من كشف الحسابات ويصدر تحدي تحقق بديلاً.
 */
final class ResendAuthChallenge
{
    public function __construct(
        private readonly ContactNormalizer $normalizer,
        private readonly AuthChallengeService $challenges,
    ) {}

    /** All account outcomes share one generic result; only throttling includes a retry delay.
     * تتشارك حالات الحساب نتيجة عامة واحدة؛ ويعيد تجاوز الحد فقط مدة الانتظار.
     */
    public function execute(ResendAuthChallengeData $data): ResendAuthChallengeResult
    {
        $key = (string) config('identity.challenge.hash_key');
        if (strlen($key) < 32) {
            throw new RuntimeException('IDENTITY_CHALLENGE_HASH_KEY must contain at least 32 characters.');
        }

        $window = max(1, (int) config('identity.resend.decay_seconds', 900));
        $source = hash_hmac('sha256', $data->sourceAddress, $key);
        if (! $this->consumeLimit('identity:resend:source:'.$source, (int) config('identity.resend.source_attempts', 10), $window)) {
            return new ResendAuthChallengeResult(false, RateLimiter::availableIn('identity:resend:source:'.$source));
        }

        try {
            $normalized = $this->normalizer->normalize($data->contact);
        } catch (InvalidArgumentException) {
            return new ResendAuthChallengeResult(true);
        }

        // Hash canonical contact data before cache use; raw personal information never appears in cache keys.
        // نشتق المفتاح من جهة الاتصال الموحدة قبل التخزين المؤقت كي لا تظهر بيانات شخصية في مفاتيح Cache.
        $contactKey = hash_hmac('sha256', $normalized->type->value.'|'.$normalized->value, $key);
        if (! $this->consumeLimit('identity:resend:contact:'.$contactKey, (int) config('identity.resend.contact_attempts', 3), $window)) {
            return new ResendAuthChallengeResult(false, RateLimiter::availableIn('identity:resend:contact:'.$contactKey));
        }

        if (! $this->challenges->supports($normalized->type)) {
            return new ResendAuthChallengeResult(true);
        }

        // Charge both buckets before lookup so existing and absent contacts receive the same observable policy.
        // نحتسب الحدين قبل البحث كي تخضع جهات الاتصال الموجودة وغير الموجودة للسياسة الظاهرة نفسها.
        $contact = UserContact::query()
            ->where('type', $normalized->type->value)
            ->where('value', $normalized->value)
            ->first();
        if ($contact === null) {
            return new ResendAuthChallengeResult(true);
        }

        $user = User::query()->whereKey($contact->user_id)->first();
        if ($user === null
            || $user->status !== UserStatus::PendingVerification
            || ! $contact->is_primary
            || $contact->verified_at !== null) {
            return new ResendAuthChallengeResult(true);
        }

        $this->challenges->issue($user, $contact, AuthChallengePurpose::VerifyContact);

        return new ResendAuthChallengeResult(true);
    }

    private function consumeLimit(string $key, int $maximum, int $decaySeconds): bool
    {
        // The configured shared cache keeps limits consistent across application instances.
        // يحافظ مخزن Cache المشترك المهيأ على اتساق الحدود بين نسخ التطبيق.
        if (RateLimiter::tooManyAttempts($key, max(1, $maximum))) {
            return false;
        }

        RateLimiter::hit($key, $decaySeconds);

        return true;
    }
}
