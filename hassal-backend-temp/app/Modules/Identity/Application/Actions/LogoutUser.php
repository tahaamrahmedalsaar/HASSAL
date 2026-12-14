<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Domain\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Revokes only the personal access token used for the authenticated request.
 * يبطل رمز الوصول الشخصي المستخدم في الطلب المصادق عليه فقط.
 */
final class LogoutUser
{
    public function execute(User $user): bool
    {
        $currentToken = $user->currentAccessToken();

        if (! $currentToken instanceof PersonalAccessToken) {
            return false;
        }

        $currentToken->delete();

        return true;
    }
}
