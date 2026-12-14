<?php

namespace App\Modules\Identity\Domain\Contracts;

use App\Modules\Identity\Domain\Models\User;

/** Defines Identity's outbound port for issuing a user's personal access token.
 * يعرّف منفذ Identity الخارجي لإصدار رمز الوصول الشخصي للمستخدم.
 */
interface PersonalAccessTokenIssuer
{
    /** Issue a token and return its plaintext value exactly once.
     * يصدر الرمز ويعيد قيمته الخام مرة واحدة فقط.
     */
    public function issue(User $user): string;
}
