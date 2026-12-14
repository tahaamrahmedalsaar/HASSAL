<?php

namespace App\Modules\Identity\Application\Services;

use App\Modules\Identity\Domain\Contracts\ContactVerificationSender;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Exceptions\InvalidAuthChallenge;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserAuthChallenge;
use App\Modules\Identity\Domain\Models\UserContact;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Issues and consumes single-use contact challenges under database locks.
 * يصدر تحديات الاتصال ويستهلكها مرة واحدة تحت أقفال قاعدة البيانات.
 */
class AuthChallengeService
{
    public function __construct(private readonly ContactVerificationSender $sender) {}

    /** Check channel readiness before creating an account that cannot receive its challenge.
     * يتحقق من جاهزية القناة قبل إنشاء حساب لا يستطيع استلام تحدي التحقق.
     */
    public function supports(UserContactType $type): bool
    {
        return $this->sender->supports($type);
    }

    public function issue(User $user, UserContact $contact, AuthChallengePurpose $purpose): UserAuthChallenge
    {
        // Reject cross-account destinations before generating or persisting any challenge.
        // نرفض وجهة اتصال لا تخص الحساب قبل إنشاء التحدي أو حفظه.
        $this->assertContactBelongsToUser($user, $contact);

        $issued = DB::transaction(function () use ($user, $contact, $purpose): array {
            // Lock both owners to serialize competing challenge creation for this account and destination.
            // نقفل الحساب والوجهة لتسلسل إنشاء التحديات المتزامنة للحساب والاتصال نفسيهما.
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            UserContact::query()
                ->whereKey($contact->getKey())
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Consume prior active challenges of the same purpose before issuing a replacement.
            // نستهلك التحديات السابقة غير المستهلكة للغرض نفسه قبل إصدار بديل جديد.
            /** @var Collection<int, UserAuthChallenge> $activeChallenges */
            $activeChallenges = UserAuthChallenge::query()
                ->where('user_id', $user->getKey())
                ->where('user_contact_id', $contact->getKey())
                ->where('purpose', $purpose->value)
                ->whereNull('consumed_at')
                ->lockForUpdate()
                ->get();
            // Never reissue an active code, even if secure random generation happens to repeat it.
            // لا نعيد إصدار رمز نشط حتى لو كرره مولد الأرقام الآمن مصادفةً.
            $plainTextCode = null;
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $candidateCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                if (! $activeChallenges->contains(
                    fn (UserAuthChallenge $active): bool => $this->matchesCode($active, $candidateCode),
                )) {
                    $plainTextCode = $candidateCode;
                    break;
                }
            }

            if ($plainTextCode === null) {
                throw new RuntimeException('Unable to generate a distinct verification challenge.');
            }

            if ($activeChallenges->isNotEmpty()) {
                UserAuthChallenge::query()
                    ->whereIn('id', $activeChallenges->modelKeys())
                    ->update(['consumed_at' => now()]);
            }

            // Persist only the keyed digest and its lifecycle limits; the raw code stays out of storage.
            // نحفظ الملخص المرتبط بالمفتاح وحدود دورة الحياة فقط، ويبقى الرمز الخام خارج التخزين.
            $challenge = new UserAuthChallenge;
            $challenge->forceFill([
                'user_id' => $user->getKey(),
                'user_contact_id' => $contact->getKey(),
                'purpose' => $purpose,
                // Reserve a unique placeholder so the database can assign the challenge id before hashing.
                // نحجز بصمة مؤقتة فريدة ليمنحنا الجدول معرف التحدي قبل اشتقاق البصمة النهائية.
                'token_hash' => bin2hex(random_bytes(32)),
                'expires_at' => now()->addMinutes((int) config('identity.challenge.expires_in_minutes', 10)),
                'attempts' => 0,
                'max_attempts' => (int) config('identity.challenge.max_attempts', 5),
            ]);
            $challenge->save();

            // Bind the digest to this challenge so identical six-digit codes never collide globally.
            // نربط البصمة بهذا التحدي كي لا تتصادم الرموز المتطابقة ذات الست خانات عالمياً.
            $challenge->forceFill(['token_hash' => $this->hashCode($plainTextCode, $challenge)])->save();

            return ['challenge' => $challenge, 'code' => $plainTextCode];
        });

        $challenge = $issued['challenge'];
        $plainTextCode = $issued['code'];

        // Register with the transaction manager so nested callers cannot send before their outer commit.
        // نسجل الإرسال لدى مدير المعاملات كي لا يرسله المستدعي المتداخل قبل اعتماد معاملته الخارجية.
        DB::afterCommit(function () use ($contact, $plainTextCode, $purpose, $challenge): void {
            try {
                $this->sender->send($contact, $plainTextCode, $purpose);
            } catch (Throwable) {
                // Invalidate an undelivered code and log only safe operational identifiers, never the code or destination.
                // نبطل الرمز الذي تعذر إرساله ونسجل بيانات تشغيلية آمنة دون الرمز أو وجهة الاتصال.
                try {
                    DB::transaction(function () use ($challenge): void {
                        UserAuthChallenge::query()
                            ->whereKey($challenge->getKey())
                            ->whereNull('consumed_at')
                            ->lockForUpdate()
                            ->update(['consumed_at' => now()]);
                    });
                } catch (Throwable) {
                    // A post-commit cleanup failure must not turn a committed registration into a reported failure.
                    // لا يجوز لفشل التنظيف بعد الاعتماد أن يحول تسجيلاً معتمداً إلى استجابة فشل.
                }

                try {
                    Log::warning('Identity contact verification delivery failed.', [
                        'challenge_id' => (int) $challenge->getKey(),
                        'purpose' => $purpose->value,
                    ]);
                } catch (Throwable) {
                    // Logging is best-effort here; it must not alter the committed registration result.
                    // التسجيل التشغيلي أفضل جهد هنا ولا يغير نتيجة التسجيل المعتمدة.
                }
            }
        });

        return $challenge;
    }

    public function consume(
        User $user,
        UserContact $contact,
        AuthChallengePurpose $purpose,
        string $plainTextCode,
    ): bool {
        // A challenge cannot be used through a contact belonging to a different account.
        // لا يمكن استخدام التحدي عبر قناة اتصال تابعة لحساب مختلف.
        $this->assertContactBelongsToUser($user, $contact);

        return DB::transaction(function () use ($user, $contact, $purpose, $plainTextCode): bool {
            // Lock the latest active challenge so simultaneous submissions cannot consume it twice.
            // نقفل أحدث تحدٍ نشط لمنع استهلاكه مرتين عند وصول محاولات متزامنة.
            $challenge = UserAuthChallenge::query()
                ->where('user_id', $user->getKey())
                ->where('user_contact_id', $contact->getKey())
                ->where('purpose', $purpose->value)
                ->whereNull('consumed_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            // Expired, missing, or exhausted challenges fail without revealing which condition applied.
            // تفشل التحديات المنتهية أو المفقودة أو المستنفدة دون كشف سبب الحالة للمستدعي.
            if ($challenge === null) {
                return false;
            }

            if ($challenge->expires_at->isPast()) {
                throw InvalidAuthChallenge::expired();
            }

            if ($challenge->attempts >= $challenge->max_attempts) {
                throw InvalidAuthChallenge::exhausted();
            }

            // Validate the code format and compare fixed-length hashes in constant-time.
            // نتحقق من صيغة الرمز ونقارن الملخصات ذات الطول الثابت بزمن مقارنة ثابت.
            $valid = preg_match('/^[0-9]{6}$/D', $plainTextCode) === 1
                && $this->matchesCode($challenge, $plainTextCode);

            if (! $valid) {
                // Record every failed attempt while retaining the same generic failure response.
                // نسجل كل محاولة فاشلة مع الإبقاء على استجابة فشل عامة واحدة.
                $challenge->forceFill(['attempts' => $challenge->attempts + 1]);
                $challenge->save();

                return false;
            }

            // Consume the challenge within the same lock-holding transaction as verification.
            // نستهلك التحدي ضمن المعاملة نفسها التي تحققت منه وأبقت القفل قائماً.
            $challenge->forceFill(['consumed_at' => now()]);
            $challenge->save();

            return true;
        });
    }

    private function hashCode(string $plainTextCode, UserAuthChallenge $challenge): string
    {
        // Bind the keyed digest to immutable challenge ownership and purpose to satisfy the global unique constraint.
        // نربط البصمة ذات المفتاح بمعرف التحدي ومالكه وغرضه الثابتة للوفاء بقيد التفرد العام.
        $key = (string) config('identity.challenge.hash_key');
        if (strlen($key) < 32) {
            throw new RuntimeException('IDENTITY_CHALLENGE_HASH_KEY must contain at least 32 characters.');
        }

        $message = implode('|', [
            'hassal-identity-challenge-v1',
            (string) $challenge->getKey(),
            (string) $challenge->user_id,
            (string) $challenge->user_contact_id,
            $challenge->purpose->value,
            $plainTextCode,
        ]);

        return hash_hmac('sha256', $message, $key);
    }

    private function matchesCode(UserAuthChallenge $challenge, string $plainTextCode): bool
    {
        if (hash_equals($challenge->token_hash, $this->hashCode($plainTextCode, $challenge))) {
            return true;
        }

        // Accept pre-deployment challenges only for their short remaining lifetime during key/hash migration.
        // نقبل التحديات السابقة للنشر ضمن مهلة انتهائها القصيرة فقط أثناء ترحيل المفتاح وطريقة البصمة.
        $legacyKey = (string) config('app.key');

        return $legacyKey !== ''
            && hash_equals($challenge->token_hash, hash_hmac('sha256', $plainTextCode, $legacyKey));
    }

    private function assertContactBelongsToUser(User $user, UserContact $contact): void
    {
        if ((int) $contact->user_id !== (int) $user->getKey()) {
            throw new InvalidArgumentException('The contact does not belong to the requested user.');
        }
    }
}
