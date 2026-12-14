<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\AddUserContactData;
use App\Modules\Identity\Application\Services\AuthChallengeService;
use App\Modules\Identity\Application\Services\ContactNormalizer;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserContact;
use App\Modules\Shared\Application\Idempotency\ExecuteIdempotentRequest;
use App\Modules\Shared\Domain\Idempotency\IdempotencyScope;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Adds an unverified secondary contact and issues a CHANGE_CONTACT challenge.
 * يضيف جهة اتصال ثانوية غير متحققة ويصدر تحدي غرضه تغيير الاتصال.
 */
final class AddUserContact
{
    public function __construct(
        private readonly ContactNormalizer $normalizer,
        private readonly AuthChallengeService $challenges,
        private readonly ExecuteIdempotentRequest $idempotency,
    ) {}

    public function execute(User $user, AddUserContactData $data, string $idempotencyKey): bool
    {
        try {
            $normalized = $this->normalizer->normalize($data->value);
        } catch (InvalidArgumentException) {
            return false;
        }

        $result = $this->idempotency->execute(
            IdempotencyScope::User,
            (int) $user->getKey(),
            'identity.contact.add',
            $idempotencyKey,
            [
                'type' => $normalized->type->value,
                'value' => $normalized->value,
            ],
            function () use ($user, $normalized): array {
                $added = DB::transaction(function () use ($user, $normalized): bool {
                    $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
                    if ($lockedUser === null) {
                        return false;
                    }

                    $existing = UserContact::query()
                        ->where('type', $normalized->type->value)
                        ->where('value', $normalized->value)
                        ->lockForUpdate()
                        ->first();

                    if ($existing !== null) {
                        return false;
                    }

                    $contact = $lockedUser->contacts()->create([
                        'type' => $normalized->type,
                        'value' => $normalized->value,
                        'is_primary' => false,
                        'verified_at' => null,
                    ]);

                    $this->challenges->issue($lockedUser, $contact, AuthChallengePurpose::ChangeContact);

                    return true;
                }, 3);

                return [
                    'response_code' => $added ? 202 : 422,
                    'response_json' => [
                        'message' => $added
                            ? 'If the contact can be added, verification instructions will be sent.'
                            : 'The contact could not be added.',
                    ],
                ];
            },
        );

        return $result->status->value === 'COMPLETED' && $result->responseCode === 202;
    }
}
