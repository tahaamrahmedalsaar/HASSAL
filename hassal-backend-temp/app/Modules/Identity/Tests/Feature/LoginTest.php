<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Application\Actions\LoginUser;
use App\Modules\Identity\Application\DTOs\LoginUserData;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        DB::beginTransaction();

    }

    protected function tearDown(): void
    {
        if (DB::connection()->transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_active_verified_user_can_authenticate_with_a_normalized_email(): void
    {
        $email = 'login-'.bin2hex(random_bytes(6)).'@example.test';
        $user = User::factory()->verified()->create([
            'email' => $email,
            'password_hash' => Hash::make('correct-login-password'),
        ]);
        $this->assertNull($user->last_login_at);

        $result = app(LoginUser::class)->execute(new LoginUserData(
            identifier: '  '.strtoupper($email).'  ',
            password: 'correct-login-password',
        ));

        $this->assertSame($user->getKey(), $result->user->getKey());
        $this->assertNotNull($result->user->fresh()->last_login_at);
        $this->assertIssuedTokenIsStoredAsDigest($user, $result->plainTextToken);
    }

    public function test_active_verified_user_can_authenticate_with_a_normalized_yemeni_phone(): void
    {
        $user = User::factory()->verified()->create([
            'email' => null,
            'phone_e164' => '+967771234567',
            'password_hash' => Hash::make('correct-login-password'),
        ]);
        $this->assertNull($user->last_login_at);

        $result = app(LoginUser::class)->execute(new LoginUserData(
            identifier: '077 123 4567',
            password: 'correct-login-password',
        ));

        $this->assertSame($user->getKey(), $result->user->getKey());
        $this->assertNotNull($result->user->fresh()->last_login_at);
        $this->assertIssuedTokenIsStoredAsDigest($user, $result->plainTextToken);
    }

    public function test_raw_token_is_not_in_the_user_response_and_expired_token_is_rejected(): void
    {
        $user = User::factory()->verified()->create([
            'password_hash' => Hash::make('correct-login-password'),
        ]);
        Log::spy();

        $result = app(LoginUser::class)->execute(new LoginUserData(
            identifier: (string) $user->email,
            password: 'correct-login-password',
        ));

        $response = $this->withToken($result->plainTextToken)
            ->getJson('/api/v1/me')
            ->assertOk();

        $this->assertStringNotContainsString($result->plainTextToken, $response->getContent());
        $response->assertJsonMissingPath('data.password_hash')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.abilities');
        $this->assertArrayNotHasKey('password_hash', $response->json('data'));
        foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency', 'log'] as $level) {
            Log::shouldNotHaveReceived($level);
        }

        $storedToken = DB::table('personal_access_tokens')
            ->where('token', hash('sha256', explode('|', $result->plainTextToken, 2)[1]))
            ->firstOrFail();
        DB::table('personal_access_tokens')
            ->where('id', $storedToken->id)
            ->update(['expires_at' => now()->subSecond()]);

        $this->app['auth']->forgetGuards();

        $this->withToken($result->plainTextToken)
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public function test_unknown_identifier_returns_generic_failure_without_side_effects(): void
    {
        $this->assertGenericAuthenticationFailure(
            'missing-'.bin2hex(random_bytes(6)).'@example.test',
            'correct-login-password',
        );
    }

    public function test_wrong_password_returns_generic_failure_without_side_effects(): void
    {
        $user = $this->makeUser(UserStatus::Active, true);

        $this->assertGenericAuthenticationFailure(
            (string) $user->email,
            'incorrect-login-password',
            $user,
        );
    }

    #[DataProvider('ineligibleAccountStates')]
    public function test_ineligible_account_returns_generic_failure_without_side_effects(
        UserStatus $status,
        bool $isVerified,
    ): void {
        $user = $this->makeUser($status, $isVerified);

        $this->assertGenericAuthenticationFailure(
            (string) $user->email,
            'correct-login-password',
            $user,
        );
    }

    public function test_malformed_identifier_returns_generic_failure_without_side_effects(): void
    {
        $this->assertGenericAuthenticationFailure(
            '+966771234567',
            'correct-login-password',
        );
    }

    public function test_wildcard_token_ability_is_not_exposed_as_organization_membership(): void
    {
        $user = User::factory()->verified()->create([
            'password_hash' => Hash::make('correct-login-password'),
        ]);

        $result = app(LoginUser::class)->execute(new LoginUserData(
            identifier: (string) $user->email,
            password: 'correct-login-password',
        ));

        $storedToken = DB::table('personal_access_tokens')
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->getKey())
            ->firstOrFail();

        $this->assertSame(['*'], json_decode((string) $storedToken->abilities, true));

        $response = $this->withToken($result->plainTextToken)
            ->getJson('/api/v1/me')
            ->assertOk();

        $this->assertArrayNotHasKey('abilities', $response->json('data'));
        $this->assertArrayNotHasKey('organization_id', $response->json('data'));
        $this->assertArrayNotHasKey('membership_status', $response->json('data'));
    }

    /**
     * @return array<string, array{UserStatus, bool}>
     */
    public static function ineligibleAccountStates(): array
    {
        return [
            'pending verification' => [UserStatus::PendingVerification, false],
            'pending despite verification timestamp' => [UserStatus::PendingVerification, true],
            'active but unverified' => [UserStatus::Active, false],
            'suspended' => [UserStatus::Suspended, true],
            'closed' => [UserStatus::Closed, true],
        ];
    }

    private function makeUser(UserStatus $status, bool $isVerified): User
    {
        return User::factory()->create([
            'status' => $status,
            'verified_at' => $isVerified ? now()->subDay() : null,
            'last_login_at' => now()->subDays(2),
            'password_hash' => Hash::make('correct-login-password'),
        ]);
    }

    private function assertGenericAuthenticationFailure(
        string $identifier,
        string $password,
        ?User $user = null,
    ): void {
        $tokensBefore = DB::table('personal_access_tokens')->count();
        $lastLoginAtBefore = $user?->last_login_at?->format('U.u');

        try {
            app(LoginUser::class)->execute(new LoginUserData($identifier, $password));
            $this->fail('The login attempt should have been rejected.');
        } catch (AuthenticationException $exception) {
            $this->assertSame('The login credentials are invalid.', $exception->getMessage());
        }

        if ($user !== null) {
            $this->assertSame(
                $lastLoginAtBefore,
                $user->fresh()->last_login_at?->format('U.u'),
            );
        }

        $this->assertSame($tokensBefore, DB::table('personal_access_tokens')->count());
    }

    private function assertIssuedTokenIsStoredAsDigest(User $user, string $plainTextToken): void
    {
        $tokenParts = explode('|', $plainTextToken, 2);
        $this->assertCount(2, $tokenParts);

        $storedTokens = DB::table('personal_access_tokens')
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->getKey())
            ->get();

        $this->assertCount(1, $storedTokens);
        $storedToken = $storedTokens->first();
        $this->assertSame('hassal-mobile', $storedToken->name);
        $this->assertSame(hash('sha256', $tokenParts[1]), $storedToken->token);
        $this->assertNotSame($plainTextToken, $storedToken->token);
        $this->assertSame(['*'], json_decode($storedToken->abilities, true));

        $createdAt = Carbon::parse($storedToken->created_at);
        $expiresAt = Carbon::parse($storedToken->expires_at);
        $this->assertEqualsWithDelta(
            (int) config('sanctum.expiration') * 60,
            $createdAt->diffInSeconds($expiresAt),
            1,
        );
    }
}
