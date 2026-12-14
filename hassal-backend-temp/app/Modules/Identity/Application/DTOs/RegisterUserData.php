<?php

namespace App\Modules\Identity\Application\DTOs;

use InvalidArgumentException;

/**
 * Carry only validated registration values from the HTTP boundary into Identity application logic.
 * ينقل بيانات التسجيل التي اجتازت التحقق فقط من حدود HTTP إلى منطق تطبيق Identity.
 */
final readonly class RegisterUserData
{
    /**
     * @throws InvalidArgumentException When both or neither contact channels are provided.
     */
    public function __construct(
        public string $name,
        public string $password,
        public ?string $email,
        public ?string $phone,
    ) {
        // Preserve the registration contract even when this DTO is built outside the HTTP request path.
        // نحافظ على عقد التسجيل حتى عند إنشاء هذا الكائن خارج مسار طلب HTTP.
        if (($email === null) === ($phone === null)) {
            throw new InvalidArgumentException('Exactly one registration contact channel must be provided.');
        }
    }
}
