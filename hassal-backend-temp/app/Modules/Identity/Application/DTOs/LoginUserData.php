<?php

namespace App\Modules\Identity\Application\DTOs;

/**
 * Carry validated login credentials from HTTP into Identity application logic.
 * ينقل بيانات الدخول التي اجتازت التحقق من HTTP إلى منطق تطبيق Identity.
 */
final readonly class LoginUserData
{
    public function __construct(
        public string $identifier,
        public string $password,
    ) {}
}
