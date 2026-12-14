<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\ChangePasswordData;
use App\Modules\Identity\Domain\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Changes an authenticated user's password and revokes all existing PATs.
 * يغير كلمة مرور المستخدم المصادق عليه ويبطل جميع رموز PAT الموجودة.
 */
final class ChangePassword
{
    public function __construct(
        private readonly RevokeUserTokens $revokeUserTokens,
    ) {}

    public function execute(User $user, ChangePasswordData $data): bool
    {
        if (! Hash::check($data->currentPassword, $user->password_hash)) {
            return false;
        }

        if (hash_equals($data->currentPassword, $data->newPassword)) {
            return false;
        }

        return DB::transaction(function () use ($user, $data): bool {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if ($lockedUser === null) {
                return false;
            }

            if (! Hash::check($data->currentPassword, $lockedUser->password_hash)) {
                return false;
            }

            $lockedUser->forceFill([
                'password_hash' => Hash::make($data->newPassword),
            ])->save();

            $this->revokeUserTokens->execute($lockedUser);

            return true;
        }, 3);
    }
}
