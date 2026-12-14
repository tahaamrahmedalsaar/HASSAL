<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Tests ownership and account eligibility for the protected Identity profile route.
 * يختبر ملكية الحساب وأهليته لمسار الملف الشخصي المحمي في Identity.
 */
final class MeTest extends TestCase
{
    private string $sourceAddress;

    protected function setUp(): void
    {
        parent::setUp();

        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        config(['identity.challenge.hash_key' => 'test-identity-challenge-key-that-is-long-enough']);
        config(['idempotency.hash_key' => 'test-idempotency-key-that-is-long-enough']);

        $this->sourceAddress = '203.0.113.'.random_int(1, 254);
        $this->withServerVariables(['REMOTE_ADDR' => $this->sourceAddress]);
        RateLimiter::clear('identity-login:source:'.$this->sourceAddress);
    }

    public function test_me_requires_a_token(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken('invalid-sentinel-token')
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public function test_valid_token_returns_only_the_authenticated_user_and_ignores_user_id(): void
    {
        $user = User::factory()->verified()->create([
            'email' => 'me-owner-'.bin2hex(random_bytes(6)).'@example.test',
            'password_hash' => Hash::make('correct-me-password'),
        ]);
        $other = User::factory()->verified()->create([
            'email' => 'me-other-'.bin2hex(random_bytes(6)).'@example.test',
        ]);

        try {
            $plainTextToken = $this->issueLoginToken($user);

            $response = $this->withToken($plainTextToken)
                ->getJson('/api/v1/me?user_id='.(string) $other->id)
                ->assertOk();

            $response->assertJsonPath('data.public_id', $user->public_id)
                ->assertJsonPath('data.status', UserStatus::Active->value)
                ->assertJsonMissingPath('data.id')
                ->assertJsonMissingPath('data.password_hash')
                ->assertJsonMissingPath('data.remember_token')
                ->assertJsonMissingPath('data.access_token');

            $this->assertSame([
                'public_id',
                'name',
                'email',
                'phone_e164',
                'status',
                'verified_at',
                'last_login_at',
            ], array_keys($response->json('data')));
            $this->assertArrayNotHasKey('token', $response->json('data'));
            $this->assertArrayNotHasKey('abilities', $response->json('data'));
            $this->assertArrayNotHasKey('password', $response->json('data'));
            $this->assertArrayNotHasKey('challenge_hash', $response->json('data'));

            $this->assertSame($user->public_id, $response->json('data.public_id'));
            $this->assertNotSame($other->public_id, $response->json('data.public_id'));
        } finally {
            $this->deleteUserAndTokens($user);
            $this->deleteUserAndTokens($other);
        }
    }

    public function test_expired_token_returns_unauthorized(): void
    {
        $user = User::factory()->verified()->create([
            'email' => 'me-expired-'.bin2hex(random_bytes(6)).'@example.test',
            'password_hash' => Hash::make('correct-me-password'),
        ]);

        try {
            $plainTextToken = $this->issueLoginToken($user);
            $secret = explode('|', $plainTextToken, 2)[1];

            DB::table('personal_access_tokens')
                ->where('token', hash('sha256', $secret))
                ->update(['expires_at' => now()->subSecond()]);

            $this->app['auth']->forgetGuards();
            $this->withToken($plainTextToken)
                ->getJson('/api/v1/me')
                ->assertUnauthorized();
        } finally {
            $this->deleteUserAndTokens($user);
        }
    }

    public function test_suspension_after_login_revokes_tokens_and_denies_me(): void
    {
        $user = User::factory()->verified()->create([
            'email' => 'me-suspended-'.bin2hex(random_bytes(6)).'@example.test',
            'password_hash' => Hash::make('correct-me-password'),
        ]);

        try {
            $plainTextToken = $this->issueLoginToken($user);
            $this->assertSame(1, DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->count());

            $user->forceFill(['status' => UserStatus::Suspended])->save();

            $this->withToken($plainTextToken)
                ->getJson('/api/v1/me')
                ->assertUnauthorized();

            $this->assertSame(0, DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->count());

            $this->app['auth']->forgetGuards();
            $this->withToken($plainTextToken)
                ->getJson('/api/v1/me')
                ->assertUnauthorized();
        } finally {
            $this->deleteUserAndTokens($user);
        }
    }

    private function issueLoginToken(User $user): string
    {
        $identifier = (string) $user->email;
        $this->clearIdentifierLimit($identifier);

        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => $identifier,
            'password' => 'correct-me-password',
        ])->assertOk();

        $plainTextToken = (string) $response->json('access_token');
        $this->assertNotSame('', $plainTextToken);

        return $plainTextToken;
    }

    private function clearIdentifierLimit(string $identifier): void
    {
        $secret = (string) config('identity.challenge.hash_key');
        $key = hash_hmac('sha256', strtolower(trim($identifier)), $secret);
        RateLimiter::clear('identity-login:identifier:'.$key);
    }

    private function deleteUserAndTokens(User $user): void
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
