<?php

namespace App\Modules\Identity\Presentation\Http\Middleware;

use App\Modules\Identity\Application\Actions\RevokeUserTokens;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rechecks account eligibility after Sanctum authentication.
 * يعيد التحقق من أهلية الحساب بعد مصادقة Sanctum.
 */
final class EnsureIdentityAccountEligible
{
    public function __construct(
        private readonly RevokeUserTokens $revokeUserTokens,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null
            || $user->status !== UserStatus::Active
            || $user->verified_at === null) {
            if ($user !== null) {
                // Suspension/closure after issuance revokes every PAT for the account.
                // تعليق الحساب أو إغلاقه بعد الإصدار يبطل جميع رموز PAT الخاصة به.
                $this->revokeUserTokens->execute($user);
            }

            abort(401, 'Unauthenticated.');
        }

        return $next($request);
    }
}
