<?php

namespace App\Modules\Identity\Application\DTOs;

/** Carries a contact candidate and one-time code into Identity without passing an HTTP request.
 * ينقل جهة الاتصال ورمز الاستخدام الواحد إلى Identity دون تمرير طلب HTTP.
 */
final readonly class VerifyUserContactData
{
    public function __construct(public string $contact, public string $code) {}
}
