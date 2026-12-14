<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\VerifyChangedContactData;
use App\Modules\Identity\Application\Services\AuthChallengeService;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Exceptions\InvalidAuthChallenge;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserContact;
use Illuminate\Support\Facades\DB;

/** Verifies a changed secondary contact without activating or changing the account.
 * يتحقق من قناة ثانوية متغيرة دون تفعيل الحساب أو تغييرها تلقائياً إلى أساسية.
 */
final class VerifyChangedUserContact
{
    public function __construct(private readonly AuthChallengeService $challenges) {}

    public function execute(User $user, VerifyChangedContactData $data): bool
    {
        return DB::transaction(function () use ($user, $data): bool {
            $contact = UserContact::query()
                ->whereKey($data->contactId)
                ->where('user_id', $user->getKey())
                ->whereNull('verified_at')
                ->lockForUpdate()
                ->first();

            if ($contact === null) {
                return false;
            }

            try {
                $consumed = $this->challenges->consume(
                    $user,
                    $contact,
                    AuthChallengePurpose::ChangeContact,
                    $data->code,
                );
            } catch (InvalidAuthChallenge) {
                return false;
            }

            if (! $consumed) {
                return false;
            }

            $verifiedAt = now();
            $contact->forceFill(['verified_at' => $verifiedAt])->save();

            $hasPrimary = UserContact::query()
                ->where('user_id', $user->getKey())
                ->where('is_primary', true)
                ->exists();

            if (! $hasPrimary) {
                $contact->forceFill(['is_primary' => true])->save();

                $lockedUser = User::query()
                    ->whereKey($user->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $attributes = ['verified_at' => $verifiedAt];
                if ($contact->type === UserContactType::Email) {
                    $attributes['email'] = $contact->value;
                } else {
                    $attributes['phone_e164'] = $contact->value;
                }
                $lockedUser->forceFill($attributes)->save();
            }

            return true;
        }, 3);
    }
}
