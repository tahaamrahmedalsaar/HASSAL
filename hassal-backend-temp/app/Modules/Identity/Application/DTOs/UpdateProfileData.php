<?php

namespace App\Modules\Identity\Application\DTOs;

use InvalidArgumentException;

/**
 * Carries only the approved profile update value into application logic.
 * ينقل فقط قيمة تحديث الملف الشخصي المعتمدة إلى منطق التطبيق.
 */
final readonly class UpdateProfileData
{
    public function __construct(public readonly string $name)
    {
        $normalizedName = trim($name);

        if ($normalizedName === '' || mb_strlen($normalizedName, 'UTF-8') > 150) {
            throw new InvalidArgumentException('The profile name is invalid.');
        }
    }
}
