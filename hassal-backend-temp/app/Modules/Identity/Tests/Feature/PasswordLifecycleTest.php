<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Application\Actions\RequestPasswordReset;
use App\Modules\Identity\Application\DTOs\ForgotPasswordData;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Infrastructure\Notifications\FakeContactVerificationSender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class PasswordLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        Cache::flush();
        config(['identity.challenge.hash_key' => 'test-identity-challenge-key-that-is-long-enough']);
        config(['idempotency.hash_key' => 'test-idempotency-key-that-is-long-enough']);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.40']);
        RateLimiter::clear('identity-password-reset-request:source:198.51.100.40');
        RateLimiter::clear('identity-password-reset:source:198.51.100.40');
        RateLimiter::clear('identity-change-password:source:198.51.100.40');
        foreach (['127.0.0.1', '::1'] as $source) {
            RateLimiter::clear('identity-password-reset-request:source:'.$source);
            RateLimiter::clear('identity-password-reset:source:'.$source);
            RateLimiter::clear('identity-change-password:source:'.$source);
        }
        app(FakeContactVerificationSender::class)->deliveries = [];
    }

    public function test_forgot_password_returns_generic_response_for_unknown_and_known_contacts(): void
    {
        $email = 'forgot-'.bin2hex(random_bytes(6)).'@example.test';
        $user = $this->createActiveUser($email);
        $this->clearForgotLimits($email);

        try {
            app(RequestPasswordReset::class)->execute(new ForgotPasswordData($email));

            $sender = app(FakeContactVerificationSender::class);
            $this->assertCount(1, $sender->deliveries);
            $this->assertSame('PASSWORD_RESET', $sender->deliveries[0]['purpose']);

            $this->clearForgotLimits('unknown-'.bin2hex(random_bytes(4)).'@example.test');
            $this->postJson('/api/v1/auth/forgot-password', [
                'identifier' => 'unknown-'.bin2hex(random_bytes(4)).'@example.test',
            ])->assertAccepted()
                ->assertExactJson([
                    'message' => 'If the account is eligible, password reset instructions will be sent.',
                ]);
        } finally {
            $this->deleteUserAndData($user);
        }
    }

    public function test_reset_password_changes_hash_consumes_challenge_and_revokes_tokens(): void
    {
        $email = 'reset-'.bin2hex(random_bytes(6)).'@example.test';
        $user = $this->createActiveUser($email);
        $this->clearForgotLimits($email);

        try {
            app(RequestPasswordReset::class)->execute(new ForgotPasswordData($email));
            $sender = app(FakeContactVerificationSender::class);
            $code = (string) $sender->deliveries[0]['code'];
            $oldToken = $user->createToken('hassal-mobile', ['*'], now()->addMinutes(30))->plainTextToken;

            $this->clearResetLimits($email);
            $this->postJson('/api/v1/auth/reset-password', [
                'identifier' => '  '.strtoupper($email).'  ',
                'code' => $code,
                'password' => 'new-long-password-123',
                'password_confirmation' => 'new-long-password-123',
            ])->assertOk()
                ->assertExactJson(['message' => 'The password has been reset.']);

            $this->assertTrue(Hash::check('new-long-password-123', $user->fresh()->password_hash));
            $this->assertFalse(Hash::check('old-test-password', $user->fresh()->password_hash));
            $this->assertSame(0, DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->count());

            $this->app['auth']->forgetGuards();
            $this->withToken($oldToken)
                ->getJson('/api/v1/me')
                ->assertUnauthorized();

            $this->clearResetLimits($email);
            $this->postJson('/api/v1/auth/reset-password', [
                'identifier' => $email,
                'code' => $code,
                'password' => 'another-long-password-123',
                'password_confirmation' => 'another-long-password-123',
            ])->assertUnprocessable();
        } finally {
            $this->deleteUserAndData($user);
        }
    }

    public function test_reset_password_rejects_wrong_expired_and_malformed_codes_without_password_change(): void
    {
        $email = 'reset-fail-'.bin2hex(random_bytes(6)).'@example.test';
        $user = $this->createActiveUser($email);
        $this->clearForgotLimits($email);

        try {
            app(RequestPasswordReset::class)->execute(new ForgotPasswordData($email));
            $sender = app(FakeContactVerificationSender::class);
            $code = (string) $sender->deliveries[0]['code'];

            $this->clearResetLimits($email);
            $this->postJson('/api/v1/auth/reset-password', [
                'identifier' => $email,
                'code' => str_pad((string) (((int) $code + 1) % 1_000_000), 6, '0', STR_PAD_LEFT),
                'password' => 'wrong-code-new-password',
                'password_confirmation' => 'wrong-code-new-password',
            ])->assertUnprocessable();

            $this->assertTrue(Hash::check('old-test-password', $user->fresh()->password_hash));

            DB::table('user_auth_challenges')->update(['expires_at' => now()->subSecond()]);

            $this->clearResetLimits($email);
            $this->postJson('/api/v1/auth/reset-password', [
                'identifier' => $email,
                'code' => $code,
                'password' => 'expired-code-new-password',
                'password_confirmation' => 'expired-code-new-password',
            ])->assertUnprocessable();

            $this->assertTrue(Hash::check('old-test-password', $user->fresh()->password_hash));

            $this->clearResetLimits($email);
            $this->postJson('/api/v1/auth/reset-password', [
                'identifier' => $email,
                'code' => '12',
                'password' => 'malformed-code-password',
                'password_confirmation' => 'malformed-code-password',
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['code']);
        } finally {
            $this->deleteUserAndData($user);
        }
    }

    public function test_change_password_requires_current_password_updates_hash_and_revokes_current_tokens(): void
    {
        $email = 'change-'.bin2hex(random_bytes(6)).'@example.test';
        $user = $this->createActiveUser($email);
        $this->clearForgotLimits($email);

        try {
            $login = $this->postJson('/api/v1/auth/login', [
                'identifier' => $email,
                'password' => 'old-test-password',
            ])->assertOk();
            $oldToken = (string) $login->json('access_token');
            $this->clearChangeLimits($user);

            $this->postJson('/api/v1/auth/change-password', [
                'current_password' => 'wrong-current-password',
                'password' => 'changed-long-password-123',
                'password_confirmation' => 'changed-long-password-123',
            ], ['Authorization' => 'Bearer '.$oldToken])
                ->assertUnprocessable();

            $this->app['auth']->forgetGuards();
            $this->withToken($oldToken)
                ->getJson('/api/v1/me')
                ->assertOk();

            $this->postJson('/api/v1/auth/change-password', [
                'current_password' => 'old-test-password',
                'password' => 'changed-long-password-123',
                'password_confirmation' => 'changed-long-password-123',
            ], ['Authorization' => 'Bearer '.$oldToken])
                ->assertOk()
                ->assertExactJson(['message' => 'The password has been changed.']);

            $this->assertTrue(Hash::check('changed-long-password-123', $user->fresh()->password_hash));
            $this->assertSame(0, DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->count());

            $this->app['auth']->forgetGuards();
            $this->withToken($oldToken)
                ->getJson('/api/v1/me')
                ->assertUnauthorized();
        } finally {
            $this->deleteUserAndData($user);
        }
    }

    public function test_forgot_password_rate_limit_returns_retry_after(): void
    {
        $identifierPrefix = 'rate-reset-'.bin2hex(random_bytes(6));

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $identifier = $identifierPrefix.'-'.$attempt.'@example.test';
            $this->clearForgotLimits($identifier);
            $this->postJson('/api/v1/auth/forgot-password', [
                'identifier' => $identifier,
            ])->assertAccepted();
        }

        $this->postJson('/api/v1/auth/forgot-password', [
            'identifier' => $identifierPrefix.'-overflow@example.test',
        ])->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->clearForgotLimits($identifierPrefix.'-overflow@example.test');
        RateLimiter::clear('identity-password-reset-request:source:198.51.100.40');
    }

    private function createActiveUser(string $email): User
    {
        $user = User::factory()->verified()->create([
            'email' => $email,
            'phone_e164' => null,
            'password_hash' => Hash::make('old-test-password'),
        ]);

        $user->contacts()->create([
            'type' => UserContactType::Email,
            'value' => $email,
            'is_primary' => true,
            'verified_at' => now(),
        ]);

        return $user;
    }

    private function clearForgotLimits(string $identifier): void
    {
        $secret = (string) config('identity.challenge.hash_key');
        $identifierKey = hash_hmac('sha256', strtolower(trim($identifier)), $secret);
        RateLimiter::clear('identity-password-reset-request:identifier:'.$identifierKey);
    }

    private function clearResetLimits(string $identifier): void
    {
        $secret = (string) config('identity.challenge.hash_key');
        $identifierKey = hash_hmac('sha256', strtolower(trim($identifier)), $secret);
        RateLimiter::clear('identity-password-reset:identifier:'.$identifierKey);
        RateLimiter::clear('identity-password-reset:source:198.51.100.40');
    }

    private function clearChangeLimits(User $user): void
    {
        foreach (['198.51.100.40', '127.0.0.1', '::1'] as $source) {
            RateLimiter::clear('identity-change-password:source:'.$source);
        }
        RateLimiter::clear('identity-change-password:user:'.$user->getAuthIdentifier());
    }

    private function deleteUserAndData(User $user): void
    {
        DB::table('personal_access_tokens')
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->getKey())
            ->delete();
        DB::table('user_auth_challenges')->where('user_id', $user->getKey())->delete();
        DB::table('user_contacts')->where('user_id', $user->getKey())->delete();
        $user->delete();
    }
}
