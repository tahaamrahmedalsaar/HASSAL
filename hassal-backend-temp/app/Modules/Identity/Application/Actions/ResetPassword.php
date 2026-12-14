<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\ResetPasswordData;
use App\Modules\Identity\Application\Services\AuthChallengeService;
use App\Modules\Identity\Application\Services\ContactNormalizer;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Exceptions\InvalidAuthChallenge;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserContact;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * Consumes a password-reset challenge and replaces the password, revoking PATs.
 * يستهلك تحدي إعادة تعيين كلمة المرور ويستبدل كلمة المرور ويبطل رموز PAT.
 */
final class ResetPassword
{
    public function __construct(
        private readonly ContactNormalizer $normalizer,
        private readonly AuthChallengeService $challenges,
        private readonly RevokeUserTokens $revokeUserTokens,
    ) {}

    public function execute(ResetPasswordData $data): bool
    {
        try {
            $normalized = $this->normalizer->normalize($data->identifier);
        } catch (InvalidArgumentException) {
            return false;
        }

        return DB::transaction(function () use ($normalized, $data): bool {
            $contact = UserContact::query()
                ->where('type', $normalized->type->value)
                ->where('value', $normalized->value)
                ->where('is_primary', true)
                ->whereNotNull('verified_at')
                ->lockForUpdate()
                ->first();

            if ($contact === null) {
                return false;
            }

            $user = User::query()
                ->whereKey($contact->user_id)
                ->lockForUpdate()
                ->first();

            if ($user === null
                || $user->status !== UserStatus::Active
                || $user->verified_at === null) {
                return false;
            }

            try {
                $consumed = $this->challenges->consume(
                    $user,
                    $contact,
                    AuthChallengePurpose::PasswordReset,
                    $data->code,
                );
            } catch (InvalidAuthChallenge) {
                return false;
            }

            if (! $consumed) {
                return false;
            }

            $user->forceFill([
                'password_hash' => Hash::make($data->password),
            ])->save();

            $this->revokeUserTokens->execute($user);

            return true;
        }, 3);
    }
}
