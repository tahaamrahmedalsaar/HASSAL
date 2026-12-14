<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Infrastructure\Notifications\FakeContactVerificationSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Exercises the Identity-owned guest API routes against the MySQL-backed actions.
 * يختبر واجهات Identity العامة المملوكة للوحدة مع Actions المتصلة بـ MySQL.
 */
final class IdentityAuthHttpTest extends TestCase
{
    private string $sourceAddress;

    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        config(['identity.challenge.hash_key' => 'test-identity-challenge-key-that-is-long-enough']);
        config(['idempotency.hash_key' => 'test-idempotency-key-that-is-long-enough']);
        // Give each test an isolated client address so production throttles do not depend on test order.
        // نخصص عنوان عميل لكل اختبار كي لا تعتمد حدود الإنتاج على ترتيب الاختبارات.
        $this->sourceAddress = '192.0.2.'.random_int(1, 254);
        $this->withServerVariables(['REMOTE_ADDR' => $this->sourceAddress]);
        RateLimiter::clear('identity-login:source:'.$this->sourceAddress);
        $sender = app(FakeContactVerificationSender::class);
        $sender->deliveries = [];
    }

    public function test_login_endpoint_returns_a_token_for_an_active_verified_user(): void
    {
        $email = 'http-login-'.bin2hex(random_bytes(6)).'@example.test';
        $user = User::factory()->verified()->create([
            'email' => $email,
            'password_hash' => Hash::make('correct-http-password'),
        ]);
        $this->clearIdentifierLimit($email);

        try {
            $response = $this->postJson('/api/v1/auth/login', [
                'identifier' => '  '.strtoupper($email).'  ',
                'password' => 'correct-http-password',
            ])->assertOk();

            $response->assertJsonPath('token_type', 'Bearer')
                ->assertJsonPath('user.public_id', $user->public_id)
                ->assertJsonStructure(['message', 'access_token', 'token_type', 'user']);

            $plainTextToken = (string) $response->json('access_token');
            $this->assertNotSame('', $plainTextToken);
            $this->assertArrayNotHasKey('password_hash', $response->json('user'));
            $this->assertArrayNotHasKey('remember_token', $response->json('user'));
            $this->assertArrayNotHasKey('abilities', $response->json('user'));
            $this->assertCount(1, DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->get());
            $this->assertNotNull($user->fresh()->last_login_at);
        } finally {
            DB::table('personal_access_tokens')->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())->delete();
            $user->delete();
        }
    }

    public function test_login_rejects_invalid_payload_and_unknown_credentials_generically(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'user@example.test',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'user@example.test',
            'password' => 'wrong-password',
            'user_id' => 123,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);

        $this->clearIdentifierLimit('missing-credentials@example.test');
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'missing-credentials@example.test',
            'password' => 'wrong-password',
        ])->assertUnauthorized()
            ->assertExactJson(['message' => 'The login credentials are invalid.']);
    }

    public function test_login_source_limit_returns_retry_after_and_is_shared_within_the_minute(): void
    {
        $this->clearIdentifierLimit('source-limit-a@example.test');
        $this->clearIdentifierLimit('source-limit-b@example.test');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'identifier' => $attempt % 2 === 0 ? 'source-limit-a@example.test' : 'source-limit-b@example.test',
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'source-limit-c@example.test',
            'password' => 'wrong-password',
        ])->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->clearIdentifierLimit('source-limit-c@example.test');
        RateLimiter::clear('identity-login:source:'.$this->sourceAddress);
    }

    public function test_login_identifier_limit_is_keyed_by_the_normalized_hashed_identifier(): void
    {
        $identifier = '  Identifier-Limit@Example.Test  ';
        $normalized = 'identifier-limit@example.test';
        $this->clearIdentifierLimit($normalized);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $source = '198.51.100.'.($attempt + 1);
            $this->withServerVariables(['REMOTE_ADDR' => $source])
                ->postJson('/api/v1/auth/login', [
                    'identifier' => $attempt === 0 ? $identifier : $normalized,
                    'password' => 'wrong-password',
                ])->assertUnauthorized();
            RateLimiter::clear('identity-login:source:'.$source);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
            ->postJson('/api/v1/auth/login', [
                'identifier' => $normalized,
                'password' => 'wrong-password',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->clearIdentifierLimit($normalized);
    }

    public function test_registration_and_verification_are_exposed_as_versioned_json_endpoints(): void
    {
        $email = 'http-'.bin2hex(random_bytes(6)).'@example.test';
        $idempotencyKey = 'http-register-'.bin2hex(random_bytes(8));
        $sender = app(FakeContactVerificationSender::class);

        try {
            $payload = [
                'name' => 'HTTP Registration Customer',
                'email' => $email,
                'password' => 'long-http-password',
                'password_confirmation' => 'long-http-password',
            ];

            $this->withHeader('Idempotency-Key', $idempotencyKey)
                ->postJson('/api/v1/auth/register', $payload)
                ->assertAccepted();

            $this->withHeader('Idempotency-Key', $idempotencyKey)
                ->postJson('/api/v1/auth/register', $payload)
                ->assertAccepted();
            $this->assertCount(1, $sender->deliveries);

            $this->postJson('/api/v1/auth/verify-contact', [
                'contact' => $email,
                'code' => $sender->deliveries[0]['code'],
            ])->assertOk();

            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertSame('ACTIVE', $user->status->value);
        } finally {
            $this->deleteAccountByEmail($email);
            DB::table('idempotency_keys')->where('operation', 'identity.register')->where('key', $idempotencyKey)->delete();
        }
    }

    public function test_resend_returns_a_generic_accepted_response_and_verification_validation_is_bounded(): void
    {
        $email = 'http-resend-'.bin2hex(random_bytes(6)).'@example.test';
        $idempotencyKey = 'http-resend-key-'.bin2hex(random_bytes(8));
        $sender = app(FakeContactVerificationSender::class);

        try {
            $this->withHeader('Idempotency-Key', $idempotencyKey)
                ->postJson('/api/v1/auth/register', [
                    'name' => 'HTTP Resend Customer',
                    'email' => $email,
                    'password' => 'long-http-password',
                    'password_confirmation' => 'long-http-password',
                ])->assertAccepted();

            $this->postJson('/api/v1/auth/resend-challenge', ['contact' => $email])
                ->assertAccepted()
                ->assertJson(['message' => 'If the contact can receive a challenge, instructions will be sent.']);
            $this->assertCount(2, $sender->deliveries);

            $this->postJson('/api/v1/auth/resend-challenge', ['contact' => 'missing-'.bin2hex(random_bytes(4)).'@example.test'])
                ->assertAccepted()
                ->assertExactJson(['message' => 'If the contact can receive a challenge, instructions will be sent.']);

            $this->postJson('/api/v1/auth/verify-contact', ['contact' => $email, 'code' => '12'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['code']);
        } finally {
            $this->deleteAccountByEmail($email);
            DB::table('idempotency_keys')->where('operation', 'identity.register')->where('key', $idempotencyKey)->delete();
        }
    }

    public function test_registration_requires_a_well_formed_idempotency_header(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Invalid Header Customer',
            'email' => 'invalid-header@example.test',
            'password' => 'long-http-password',
            'password_confirmation' => 'long-http-password',
        ])->assertBadRequest()->assertJsonPath('code', 'INVALID_IDEMPOTENCY_KEY');
    }

    public function test_registration_rejects_fields_outside_its_contract(): void
    {
        $this->withHeader('Idempotency-Key', 'http-unknown-field-'.bin2hex(random_bytes(6)))
            ->postJson('/api/v1/auth/register', [
                'name' => 'Unknown Field Customer',
                'email' => 'unknown-field@example.test',
                'password' => 'long-http-password',
                'password_confirmation' => 'long-http-password',
                'role' => 'administrator',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
    }

    public function test_registration_rejects_submitting_email_and_phone_together(): void
    {
        $this->withHeader('Idempotency-Key', 'http-both-contacts-'.bin2hex(random_bytes(5)))
            ->postJson('/api/v1/auth/register', [
                'name' => 'Two Contacts Customer',
                'email' => 'both-channels@example.test',
                'phone' => '0771234567',
                'password' => 'long-http-password',
                'password_confirmation' => 'long-http-password',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'phone']);
    }

    private function clearIdentifierLimit(string $identifier): void
    {
        $secret = (string) config('identity.challenge.hash_key');
        $identifierKey = hash_hmac('sha256', strtolower(trim($identifier)), $secret);
        RateLimiter::clear('identity-login:identifier:'.$identifierKey);
    }

    private function deleteAccountByEmail(string $email): void
    {
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            return;
        }

        DB::table('user_auth_challenges')->where('user_id', $user->getKey())->delete();
        DB::table('user_contacts')->where('user_id', $user->getKey())->delete();
        $user->delete();
    }
}
