<?php

namespace App\Modules\Identity\Domain\Enums;

/** Supported one-time authentication challenge purposes.
 * أغراض تحديات المصادقة ذات الاستخدام الواحد.
 */
enum AuthChallengePurpose: string
{
    case VerifyContact = 'VERIFY_CONTACT';
    case PasswordReset = 'PASSWORD_RESET';
    case ChangeContact = 'CHANGE_CONTACT';
}
