<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Applies an administrative terminal account status and revokes every active PAT atomically.
 * يطبق حالة حساب إدارية نهائية ويبطل جميع رموز PAT النشطة ضمن معاملة واحدة.
 */
final class SuspendOrCloseAccount
{
    public function __construct(
        private readonly RevokeUserTokens $revokeUserTokens,
    ) {}

    public function execute(User $user, UserStatus $status): void
    {
        if ($status !== UserStatus::Suspended && $status !== UserStatus::Closed) {
            throw new InvalidArgumentException('Only suspended or closed account states are accepted.');
        }

        DB::transaction(function () use ($user, $status): void {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if ($lockedUser === null) {
                throw new InvalidArgumentException('The target account could not be found.');
            }

            $lockedUser->forceFill(['status' => $status])->save();
            $this->revokeUserTokens->execute($lockedUser);
        }, 3);
    }
}
