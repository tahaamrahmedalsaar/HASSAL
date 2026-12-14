<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\UpdateProfileData;
use App\Modules\Identity\Domain\Models\User;
use InvalidArgumentException;

/**
 * Updates the allowlisted profile fields for an existing Identity account.
 * يحدث حقول الملف الشخصي المسموح بها لحساب Identity موجود.
 */
final class UpdateProfile
{
    public function execute(User $user, UpdateProfileData $data): User
    {
        $name = trim($data->name);

        if ($name === '' || mb_strlen($name, 'UTF-8') > 150) {
            throw new InvalidArgumentException('The profile name is invalid.');
        }

        // Name is the only mutable profile field admitted by Issue 10.1.
        // الاسم هو حقل الملف الشخصي الوحيد المسموح بتغييره في Issue 10.1.
        $user->forceFill([
            'name' => $name,
        ])->save();

        return $user->refresh();
    }
}
