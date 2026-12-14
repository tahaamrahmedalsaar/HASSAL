<?php

namespace App\Modules\Identity\Application\DTOs;

/** Carries a new secondary contact value into the application boundary.
 * ينقل قيمة جهة اتصال ثانوية جديدة إلى حدود طبقة التطبيق.
 */
final readonly class AddUserContactData
{
    public function __construct(public string $value) {}
}
