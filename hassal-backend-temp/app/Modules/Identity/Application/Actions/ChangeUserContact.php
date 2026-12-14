<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\ChangeUserContactData;
use App\Modules\Identity\Application\Services\AuthChallengeService;
use App\Modules\Identity\Application\Services\ContactNormalizer;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserContact;
use App\Modules\Shared\Application\Idempotency\ExecuteIdempotentRequest;
use App\Modules\Shared\Domain\Idempotency\IdempotencyScope;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Changes a secondary contact value and forces re-verification.
 * يغير قيمة قناة ثانوية ويجبرها على إعادة التحقق.
 */
final class ChangeUserContact
{
    public function __construct(
        private readonly ContactNormalizer $normalizer,
        private readonly AuthChallengeService $challenges,
        private readonly ExecuteIdempotentRequest $idempotency,
    ) {}

    public function execute(User $user, ChangeUserContactData $data, string $idempotencyKey): bool
    {
        try {
            $normalized = $this->normalizer->normalize($data->value);
        } catch (InvalidArgumentException) {
            return false;
        }

        $result = $this->idempotency->execute(
            IdempotencyScope::User,
            (int) $user->getKey(),
            'identity.contact.change',
            $idempotencyKey,
            [
                'contact_id' => $data->contactId,
                'type' => $normalized->type->value,
                'value' => $normalized->value,
            ],
            function () use ($user, $normalized, $data): array {
                $changed = DB::transaction(function () use ($user, $normalized, $data): bool {
                    $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
                    if ($lockedUser === null) {
                        return false;
                    }

                    $contact = UserContact::query()
                        ->whereKey($data->contactId)
                        ->where('user_id', $lockedUser->getKey())
                        ->lockForUpdate()
                        ->first();

                    if ($contact === null || $contact->type !== $normalized->type) {
                        return false;
                    }

                    $duplicate = UserContact::query()
                        ->where('id', '!=', $contact->getKey())
                        ->where('type', $normalized->type->value)
                        ->where('value', $normalized->value)
                        ->exists();

                    if ($duplicate) {
                        return false;
                    }

                    $contact->forceFill([
                        'value' => $normalized->value,
                        'verified_at' => null,
                    ])->save();

                    if ($contact->is_primary) {
                        $contact->forceFill(['is_primary' => false])->save();
                        $loginAttributes = ['verified_at' => null];
                        if ($normalized->type === UserContactType::Email) {
                            $loginAttributes['email'] = null;
                        } else {
                            $loginAttributes['phone_e164'] = null;
                        }
                        $lockedUser->forceFill($loginAttributes)->save();
                    }

                    $this->challenges->issue($lockedUser, $contact, AuthChallengePurpose::ChangeContact);

                    return true;
                }, 3);

                return [
                    'response_code' => $changed ? 200 : 422,
                    'response_json' => [
                        'message' => $changed
                            ? 'The contact was changed and requires verification.'
                            : 'The contact could not be changed.',
                    ],
                ];
            },
        );

        return $result->status->value === 'COMPLETED' && $result->responseCode === 200;
    }
}
