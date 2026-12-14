<?php

namespace App\Modules\Identity\Database\Seeders;

use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserAuthChallenge;
use App\Modules\Identity\Domain\Models\UserContact;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Seed synthetic Identity records for local development and module inspection.
 * يضيف سجلات هوية تجريبية للتطوير المحلي وفحص مكونات الوحدة.
 */
class IdentityDemoSeeder extends Seeder
{
    /**
     * Create one idempotent user/contact/challenge graph without real contact data or usable OTPs.
     * ينشئ مستخدماً وجهة اتصال وتحدياً مترابطاً دون بيانات اتصال حقيقية أو رموز OTP قابلة للاستخدام.
     */
    public function run(): void
    {
        // Use the reserved example.test domain so the seed never targets a real mailbox.
        // نستخدم النطاق المحجوز example.test كي لا تستهدف البذرة بريداً حقيقياً.
        $user = User::query()->where('email', 'identity.demo@example.test')->first();

        if ($user === null) {
            $user = (new User)->forceFill([
                'public_id' => (string) Str::ulid(),
                'name' => 'Identity Demo User',
                'email' => 'identity.demo@example.test',
                'phone_e164' => null,
                // A random password prevents the seeder from introducing a shared demo credential.
                // كلمة مرور عشوائية تمنع البذرة من إدخال بيانات دخول تجريبية مشتركة.
                'password_hash' => Str::random(64),
                'status' => UserStatus::Active,
                'verified_at' => now(),
                'last_login_at' => null,
            ]);
            $user->save();
        }

        // Reuse the reserved email contact on subsequent runs rather than creating duplicate data.
        // نعيد استخدام جهة البريد المحجوزة عند إعادة التشغيل بدلاً من تكرار السجل.
        $contact = UserContact::query()
            ->where('type', UserContactType::Email->value)
            ->where('value', 'identity.demo@example.test')
            ->first();

        if ($contact === null) {
            $contact = (new UserContact)->forceFill([
                'user_id' => $user->getKey(),
                'type' => UserContactType::Email,
                'value' => 'identity.demo@example.test',
                'is_primary' => true,
                'verified_at' => now(),
            ]);
            $contact->save();
        }

        // Stop instead of silently attaching a reserved demo address to a different account.
        // نتوقف بدلاً من ربط عنوان تجريبي محجوز بحساب آخر دون تنبيه.
        if ((int) $contact->user_id !== (int) $user->getKey()) {
            throw new RuntimeException('The reserved demo contact is already owned by another user.');
        }

        // Store a consumed challenge sample; no raw one-time code is created or persisted.
        // نخزن مثالاً لتحدٍ مستهلك، ولا ننشئ أو نحفظ رمز استخدام واحد بصورته الخام.
        $challengeHash = hash_hmac('sha256', 'identity-demo-consumed-challenge', (string) config('app.key'));
        $challenge = UserAuthChallenge::query()->where('token_hash', $challengeHash)->first();

        if ($challenge === null) {
            $challenge = (new UserAuthChallenge)->forceFill([
                'user_id' => $user->getKey(),
                'user_contact_id' => $contact->getKey(),
                'purpose' => AuthChallengePurpose::VerifyContact,
                'token_hash' => $challengeHash,
                'expires_at' => now()->addMinutes(10),
                'consumed_at' => now(),
                'attempts' => 0,
                'max_attempts' => 5,
                'created_at' => now(),
            ]);
            $challenge->save();
        }

        // Do not seed Sanctum tokens; they are bearer credentials and must come from an authenticated workflow.
        // لا نزرع رموز Sanctum؛ فهي بيانات اعتماد حاملة للصلاحية ويجب أن تصدر من تدفق مصادقة.
    }
}
