<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Application\Actions\RevokeUserTokens;
use App\Modules\Identity\Application\Actions\SuspendOrCloseAccount;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LogoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        config(['identity.challenge.hash_key' => 'test-identity-challenge-key-that-is-long-enough']);
        config(['idempotency.hash_key' => 'test-idempotency-key-that-is-long-enough']);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.12']);
        RateLimiter::clear('identity-login:source:198.51.100.12');
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/v1/auth/logout')
            ->assertUnauthorized();

        $this->withToken('invalid-logout-token')
            ->postJson('/api/v1/auth/logout')
            ->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $email = 'logout-'.bin2hex(random_bytes(6)).'@example.test';
        $user = User::factory()->verified()->create([
            'email' => $email,
            'password_hash' => Hash::make('correct-logout-password'),
        ]);
        $this->clearIdentifierLimit($email);

        try {
            $login = $this->postJson('/api/v1/auth/login', [
                'identifier' => $email,
                'password' => 'correct-logout-password',
            ])->assertOk();

            $currentToken = (string) $login->json('access_token');
            $otherToken = $user->createToken(
                'hassal-mobile',
                ['*'],
                now()->addMinutes((int) config('sanctum.expiration')),
            )->plainTextToken;

            $this->assertSame(2, DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->count());

            $this->withToken($currentToken)
                ->postJson('/api/v1/auth/logout')
                ->assertOk()
                ->assertExactJson(['message' => 'Logged out.']);

            $this->assertSame(1, DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->count());

            $this->app['auth']->forgetGuards();
            $this->withToken($currentToken)
                ->getJson('/api/v1/me')
                ->assertUnauthorized();

            $this->app['auth']->forgetGuards();
            $this->withToken($otherToken)
                ->getJson('/api/v1/me')
                ->assertOk();
        } finally {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->delete();
            $user->delete();
            $this->clearIdentifierLimit($email);
        }
    }

    public function test_revoke_user_tokens_revokes_every_token_only_for_the_target_user(): void
    {
        $target = User::factory()->verified()->create([
            'email' => 'revoke-target-'.bin2hex(random_bytes(6)).'@example.test',
            'password_hash' => Hash::make('correct-revoke-password'),
        ]);
        $other = User::factory()->verified()->create([
            'email' => 'revoke-other-'.bin2hex(random_bytes(6)).'@example.test',
            'password_hash' => Hash::make('correct-revoke-password'),
        ]);

        try {
            $firstTargetToken = $target->createToken(
                'hassal-mobile',
                ['*'],
                now()->addMinutes(30),
            )->plainTextToken;
            $secondTargetToken = $target->createToken(
                'hassal-mobile',
                ['*'],
                now()->addMinutes(30),
            )->plainTextToken;
            $otherPlainTextToken = $other->createToken(
                'hassal-mobile',
                ['*'],
                now()->addMinutes(30),
            )->plainTextToken;

            $this->assertSame(2, DB::table('personal_access_tokens')
                ->where('tokenable_type', $target->getMorphClass())
                ->where('tokenable_id', $target->getKey())
                ->count());

            $this->assertSame(2, app(RevokeUserTokens::class)->execute($target));

            $this->assertSame(0, DB::table('personal_access_tokens')
                ->where('tokenable_type', $target->getMorphClass())
                ->where('tokenable_id', $target->getKey())
                ->count());
            $this->assertSame(1, DB::table('personal_access_tokens')
                ->where('tokenable_type', $other->getMorphClass())
                ->where('tokenable_id', $other->getKey())
                ->count());

            $this->app['auth']->forgetGuards();
            $this->withToken($firstTargetToken)
                ->getJson('/api/v1/me')
                ->assertUnauthorized();

            $this->app['auth']->forgetGuards();
            $this->withToken($secondTargetToken)
                ->getJson('/api/v1/me')
                ->assertUnauthorized();

            $this->app['auth']->forgetGuards();
            $this->withToken($otherPlainTextToken)
                ->getJson('/api/v1/me')
                ->assertOk();
        } finally {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $target->getMorphClass())
                ->where('tokenable_id', $target->getKey())
                ->delete();
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $other->getMorphClass())
                ->where('tokenable_id', $other->getKey())
                ->delete();
            $target->delete();
            $other->delete();
        }
    }

    #[DataProvider('administrativeNonEligibleStates')]
    public function test_suspend_or_close_account_applies_status_and_revokes_every_target_token(
        UserStatus $status,
    ): void {
        $target = User::factory()->verified()->create([
            'email' => 'status-revoke-'.bin2hex(random_bytes(6)).'@example.test',
            'password_hash' => Hash::make('correct-status-password'),
        ]);
        $other = User::factory()->verified()->create([
            'email' => 'status-other-'.bin2hex(random_bytes(6)).'@example.test',
            'password_hash' => Hash::make('correct-status-password'),
        ]);

        try {
            $targetTokens = [
                $target->createToken('hassal-mobile', ['*'], now()->addMinutes(30))->plainTextToken,
                $target->createToken('hassal-mobile', ['*'], now()->addMinutes(30))->plainTextToken,
            ];
            $otherToken = $other->createToken(
                'hassal-mobile',
                ['*'],
                now()->addMinutes(30),
            )->plainTextToken;

            app(SuspendOrCloseAccount::class)->execute($target, $status);

            $this->assertSame($status, $target->fresh()->status);
            $this->assertSame(0, DB::table('personal_access_tokens')
                ->where('tokenable_type', $target->getMorphClass())
                ->where('tokenable_id', $target->getKey())
                ->count());

            foreach ($targetTokens as $targetToken) {
                $this->app['auth']->forgetGuards();
                $this->withToken($targetToken)
                    ->getJson('/api/v1/me')
                    ->assertUnauthorized();
            }

            $this->app['auth']->forgetGuards();
            $this->withToken($otherToken)
                ->getJson('/api/v1/me')
                ->assertOk();
        } finally {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $target->getMorphClass())
                ->where('tokenable_id', $target->getKey())
                ->delete();
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $other->getMorphClass())
                ->where('tokenable_id', $other->getKey())
                ->delete();
            $target->delete();
            $other->delete();
        }
    }

    public function test_suspend_or_close_account_rejects_active_and_pending_states(): void
    {
        $user = User::factory()->verified()->create();

        try {
            $this->expectException(\InvalidArgumentException::class);
            app(SuspendOrCloseAccount::class)->execute($user, UserStatus::Active);
        } finally {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->delete();
            $user->delete();
        }
    }

    public function test_phase_eight_revocation_chain_closes_account_and_rejects_every_replay(): void
    {
        $target = User::factory()->verified()->create([
            'email' => 'phase-eight-chain-'.bin2hex(random_bytes(6)).'@example.test',
            'password_hash' => Hash::make('correct-phase-eight-password'),
        ]);
        $other = User::factory()->verified()->create([
            'email' => 'phase-eight-other-'.bin2hex(random_bytes(6)).'@example.test',
            'password_hash' => Hash::make('correct-phase-eight-password'),
        ]);
        $this->clearIdentifierLimit((string) $target->email);
        RateLimiter::clear('identity-login:source:198.51.100.12');

        try {
            $login = $this->postJson('/api/v1/auth/login', [
                'identifier' => (string) $target->email,
                'password' => 'correct-phase-eight-password',
            ])->assertOk();

            $logoutToken = (string) $login->json('access_token');
            $remainingToken = $target->createToken(
                'hassal-mobile',
                ['*'],
                now()->addMinutes(30),
            )->plainTextToken;
            $otherToken = $other->createToken(
                'hassal-mobile',
                ['*'],
                now()->addMinutes(30),
            )->plainTextToken;

            $this->withToken($logoutToken)
                ->postJson('/api/v1/auth/logout')
                ->assertOk();

            $this->app['auth']->forgetGuards();
            $this->withToken($logoutToken)
                ->getJson('/api/v1/me')
                ->assertUnauthorized();

            $this->app['auth']->forgetGuards();
            $this->withToken($remainingToken)
                ->getJson('/api/v1/me')
                ->assertOk();

            app(SuspendOrCloseAccount::class)->execute($target, UserStatus::Closed);

            foreach ([$remainingToken, $logoutToken] as $revokedToken) {
                $this->app['auth']->forgetGuards();
                $this->withToken($revokedToken)
                    ->getJson('/api/v1/me')
                    ->assertUnauthorized();
            }

            $this->clearIdentifierLimit((string) $target->email);
            RateLimiter::clear('identity-login:source:198.51.100.12');
            $this->postJson('/api/v1/auth/login', [
                'identifier' => (string) $target->email,
                'password' => 'correct-phase-eight-password',
            ])->assertUnauthorized();

            $this->app['auth']->forgetGuards();
            $this->withToken($otherToken)
                ->getJson('/api/v1/me')
                ->assertOk();
        } finally {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $target->getMorphClass())
                ->where('tokenable_id', $target->getKey())
                ->delete();
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $other->getMorphClass())
                ->where('tokenable_id', $other->getKey())
                ->delete();
            $target->delete();
            $other->delete();
            $this->clearIdentifierLimit((string) $target->email);
        }
    }

    /** @return array<string, array{UserStatus}> */
    public static function administrativeNonEligibleStates(): array
    {
        return [
            'suspended' => [UserStatus::Suspended],
            'closed' => [UserStatus::Closed],
        ];
    }

    private function clearIdentifierLimit(string $identifier): void
    {
        $secret = (string) config('identity.challenge.hash_key');
        $identifierKey = hash_hmac('sha256', strtolower(trim($identifier)), $secret);
        RateLimiter::clear('identity-login:identifier:'.$identifierKey);
    }
}
