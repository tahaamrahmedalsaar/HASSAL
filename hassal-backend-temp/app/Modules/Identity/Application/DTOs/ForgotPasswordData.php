<?php

namespace App\Modules\Identity\Application\DTOs;

/** Carries the identifier for a generic password-reset request.
 * ينقل معرف طلب استعادة كلمة المرور دون كشف حساب العميل.
 */
final readonly class ForgotPasswordData
{
    public function __construct(public string $identifier) {}
}
