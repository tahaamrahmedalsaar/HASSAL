<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\ForgotPasswordData;
use App\Modules\Identity\Application\Services\AuthChallengeService;
use App\Modules\Identity\Application\Services\ContactNormalizer;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserContact;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Requests a password-reset challenge while returning a generic account-independent result.
 * يطلب تحدي إعادة تعيين كلمة المرور ويرجع نتيجة عامة مستقلة عن وجود الحساب.
 */
final class RequestPasswordReset
{
    public function __construct(
        private readonly ContactNormalizer $normalizer,
        private readonly AuthChallengeService $challenges,
    ) {}

    public function execute(ForgotPasswordData $data): void
    {
        try {
            $normalized = $this->normalizer->normalize($data->identifier);
        } catch (InvalidArgumentException) {
            return;
        }

        DB::transaction(function () use ($normalized): void {
            $contact = UserContact::query()
                ->where('type', $normalized->type->value)
                ->where('value', $normalized->value)
                ->where('is_primary', true)
                ->whereNotNull('verified_at')
                ->first();

            if ($contact === null) {
                return;
            }

            $user = User::query()
                ->whereKey($contact->user_id)
                ->where('status', UserStatus::Active->value)
                ->whereNotNull('verified_at')
                ->first();

            if ($user === null) {
                return;
            }

            $this->challenges->issue($user, $contact, AuthChallengePurpose::PasswordReset);
        });
    }
}
