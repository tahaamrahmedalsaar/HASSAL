<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\DeleteUserContactData;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserAuthChallenge;
use App\Modules\Identity\Domain\Models\UserContact;
use App\Modules\Shared\Application\Idempotency\ExecuteIdempotentRequest;
use App\Modules\Shared\Domain\Idempotency\IdempotencyScope;
use Illuminate\Support\Facades\DB;

/** Deletes a non-primary contact after retiring all linked active challenges.
 * يحذف قناة غير أساسية بعد إبطال جميع التحديات النشطة المرتبطة بها.
 */
final class DeleteUserContact
{
    public function __construct(private readonly ExecuteIdempotentRequest $idempotency) {}

    public function execute(User $user, DeleteUserContactData $data, string $idempotencyKey): bool
    {
        $result = $this->idempotency->execute(
            IdempotencyScope::User,
            (int) $user->getKey(),
            'identity.contact.delete',
            $idempotencyKey,
            ['contact_id' => $data->contactId],
            function () use ($user, $data): array {
                $deleted = DB::transaction(function () use ($user, $data): bool {
                    $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
                    if ($lockedUser === null) {
                        return false;
                    }

                    $contact = UserContact::query()
                        ->whereKey($data->contactId)
                        ->where('user_id', $lockedUser->getKey())
                        ->lockForUpdate()
                        ->first();

                    if ($contact === null || $contact->is_primary) {
                        return false;
                    }

                    UserAuthChallenge::query()
                        ->where('user_contact_id', $contact->getKey())
                        ->whereNull('consumed_at')
                        ->where('expires_at', '>', now())
                        ->update(['consumed_at' => now()]);

                    UserAuthChallenge::query()
                        ->where('user_contact_id', $contact->getKey())
                        ->update(['user_contact_id' => null]);

                    $contact->delete();

                    return true;
                }, 3);

                return [
                    'response_code' => $deleted ? 200 : 422,
                    'response_json' => [
                        'message' => $deleted
                            ? 'The contact has been deleted.'
                            : 'The contact could not be deleted.',
                    ],
                ];
            },
        );

        return $result->status->value === 'COMPLETED' && $result->responseCode === 200;
    }
}
