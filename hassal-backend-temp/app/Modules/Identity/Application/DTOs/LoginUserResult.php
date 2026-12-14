<?php

namespace App\Modules\Identity\Application\DTOs;

use App\Modules\Identity\Domain\Models\User;

/**
 * Carries the authenticated user and the one-time token to the presentation layer.
 * ينقل المستخدم الذي اجتاز المصادقة والرمز أحادي الإرجاع إلى طبقة العرض.
 */
final readonly class LoginUserResult
{
    public function __construct(
        public User $user,
        public string $plainTextToken,
    ) {}
}
