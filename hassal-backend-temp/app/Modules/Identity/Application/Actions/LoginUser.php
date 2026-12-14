<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\LoginUserData;
use App\Modules\Identity\Application\DTOs\LoginUserResult;
use App\Modules\Identity\Application\Services\ContactNormalizer;
use App\Modules\Identity\Domain\Contracts\PersonalAccessTokenIssuer;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * Authenticates eligible Identity accounts using their canonical primary identifier.
 * يتحقق من حسابات Identity المؤهلة باستخدام معرفها الأساسي بعد توحيد صيغته.
 */
final class LoginUser
{
    private const GENERIC_FAILURE_MESSAGE = 'The login credentials are invalid.';

    public function __construct(
        private readonly ContactNormalizer $contactNormalizer,
        private readonly PersonalAccessTokenIssuer $tokenIssuer,
    ) {}

    public function execute(LoginUserData $data): LoginUserResult
    {
        try {
            $contact = $this->contactNormalizer->normalize($data->identifier);
        } catch (InvalidArgumentException) {
            $this->rejectAuthentication();
        }

        // Search only the canonical primary account columns defined by the Identity login policy.
        // نبحث في حقول الحساب الأساسية المعيارية فقط وفق سياسة دخول Identity.
        $user = User::query()
            ->where(
                $contact->type === UserContactType::Email ? 'email' : 'phone_e164',
                $contact->value,
            )
            ->first();

        if ($user === null) {
            $this->rejectAuthentication();
        }

        // Verify the stored password before revealing whether the account is eligible to sign in.
        // نتحقق من كلمة المرور قبل تقرير أهلية الحساب، مع إبقاء نتيجة الفشل موحدة.
        if (! Hash::check($data->password, $user->password_hash)) {
            $this->rejectAuthentication();
        }

        if ($user->status !== UserStatus::Active || $user->verified_at === null) {
            $this->rejectAuthentication();
        }

        // Commit the successful-login timestamp and token together so partial login state cannot persist.
        // نعتمد وقت الدخول الناجح وإصدار الرمز معاً لمنع حفظ حالة دخول جزئية.
        return DB::transaction(function () use ($user): LoginUserResult {
            $user->forceFill(['last_login_at' => now()])->save();

            return new LoginUserResult(
                user: $user,
                plainTextToken: $this->tokenIssuer->issue($user),
            );
        });
    }

    private function rejectAuthentication(): never
    {
        throw new AuthenticationException(self::GENERIC_FAILURE_MESSAGE);
    }
}
