<?php

namespace App\Modules\Identity\Application\DTOs;

/** Carries current and replacement passwords without exposing the HTTP request.
 * ينقل كلمة المرور الحالية والبديلة دون تمرير Request إلى منطق التطبيق.
 */
final readonly class ChangePasswordData
{
    public function __construct(
        public string $currentPassword,
        public string $newPassword,
    ) {}
}
