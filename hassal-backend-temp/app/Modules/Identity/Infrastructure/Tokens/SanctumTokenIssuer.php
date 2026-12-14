<?php

namespace App\Modules\Identity\Infrastructure\Tokens;

use App\Modules\Identity\Domain\Contracts\PersonalAccessTokenIssuer;
use App\Modules\Identity\Domain\Models\User;
use RuntimeException;

/**
 * Issues first-party mobile personal access tokens through Sanctum's supported API.
 * يصدر رموز وصول شخصية لتطبيق الهاتف عبر الواجهة الرسمية المدعومة من Sanctum.
 */
final class SanctumTokenIssuer implements PersonalAccessTokenIssuer
{
    private const TOKEN_NAME = 'hassal-mobile';

    /**
     * Return Sanctum's one-time plaintext token; Sanctum stores only its SHA-256 digest.
     * يعيد نص الرمز الخام لمرة واحدة؛ ويحفظ Sanctum بصمته SHA-256 فقط.
     */
    public function issue(User $user): string
    {
        $expirationMinutes = config('sanctum.expiration');

        if (! is_int($expirationMinutes) || $expirationMinutes <= 0) {
            throw new RuntimeException('Sanctum token expiration must be configured as a positive number of minutes.');
        }

        return $user->createToken(
            self::TOKEN_NAME,
            ['*'],
            now()->addMinutes($expirationMinutes),
        )->plainTextToken;
    }
}
