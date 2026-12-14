<?php

namespace App\Modules\Identity\Application\DTOs;

/** Carries the identifier, challenge code, and new password for one reset operation.
 * ينقل معرف الحساب ورمز التحدي وكلمة المرور الجديدة لعملية إعادة تعيين واحدة.
 */
final readonly class ResetPasswordData
{
    public function __construct(
        public string $identifier,
        public string $code,
        public string $password,
    ) {}
}
