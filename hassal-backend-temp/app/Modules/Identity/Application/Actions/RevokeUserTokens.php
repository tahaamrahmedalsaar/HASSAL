<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Domain\Models\User;

/**
 * Revokes every Sanctum personal access token owned by one Identity account.
 * يبطل جميع رموز Sanctum الشخصية المملوكة لحساب Identity معيّن.
 */
final class RevokeUserTokens
{
    public function execute(User $user): int
    {
        // Use the model's existing polymorphic token relation; no schema or table-specific SQL is added.
        // يستخدم الإجراء علاقة الرموز متعددة الأشكال الموجودة دون تغيير مخطط أو إضافة SQL خاص بجدول جديد.
        return $user->tokens()->delete();
    }
}
