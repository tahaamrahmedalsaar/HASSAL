<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\SetPrimaryContactData;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserContact;
use App\Modules\Shared\Application\Idempotency\ExecuteIdempotentRequest;
use App\Modules\Shared\Domain\Idempotency\IdempotencyScope;
use Illuminate\Support\Facades\DB;

/** Atomically promotes a verified contact and synchronizes login fields.
 * يعين قناة موثقة أساسياً ويزامن حقول الدخول بصورة ذرية.
 */
final class SetPrimaryUserContact
{
    public function __construct(private readonly ExecuteIdempotentRequest $idempotency) {}

    public function execute(User $user, SetPrimaryContactData $data, string $idempotencyKey): bool
    {
        $result = $this->idempotency->execute(
            IdempotencyScope::User,
            (int) $user->getKey(),
            'identity.contact.make-primary',
            $idempotencyKey,
            ['contact_id' => $data->contactId],
            function () use ($user, $data): array {
                $changed = DB::transaction(function () use ($user, $data): bool {
                    $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
                    if ($lockedUser === null) {
                        return false;
                    }

                    $contact = UserContact::query()
                        ->whereKey($data->contactId)
                        ->where('user_id', $lockedUser->getKey())
                        ->whereNotNull('verified_at')
                        ->lockForUpdate()
                        ->first();

                    if ($contact === null) {
                        return false;
                    }

                    UserContact::query()
                        ->where('user_id', $lockedUser->getKey())
                        ->where('is_primary', true)
                        ->where('id', '!=', $contact->getKey())
                        ->lockForUpdate()
                        ->update(['is_primary' => false, 'updated_at' => now()]);

                    $contact->forceFill(['is_primary' => true])->save();

                    $attributes = ['verified_at' => $contact->verified_at];
                    if ($contact->type === UserContactType::Email) {
                        $attributes['email'] = $contact->value;
                    } else {
                        $attributes['phone_e164'] = $contact->value;
                    }
                    $lockedUser->forceFill($attributes)->save();

                    return true;
                }, 3);

                return [
                    'response_code' => $changed ? 200 : 422,
                    'response_json' => [
                        'message' => $changed
                            ? 'The primary contact has been updated.'
                            : 'The contact cannot be made primary.',
                    ],
                ];
            },
        );

        return $result->status->value === 'COMPLETED' && $result->responseCode === 200;
    }
}
