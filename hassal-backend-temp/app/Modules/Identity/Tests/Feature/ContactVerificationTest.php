<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Application\Actions\RegisterUser;
use App\Modules\Identity\Application\Actions\ResendAuthChallenge;
use App\Modules\Identity\Application\Actions\VerifyUserContact;
use App\Modules\Identity\Application\DTOs\RegisterUserData;
use App\Modules\Identity\Application\DTOs\ResendAuthChallengeData;
use App\Modules\Identity\Application\DTOs\VerifyUserContactData;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Events\UserContactVerified;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Infrastructure\Notifications\FakeContactVerificationSender;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class ContactVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        config(['identity.challenge.hash_key' => 'test-identity-challenge-key-that-is-long-enough']);
        config(['idempotency.hash_key' => 'test-idempotency-key-that-is-long-enough']);
        config(['identity.resend.contact_attempts' => 3, 'identity.resend.source_attempts' => 10]);
        RateLimiter::clear('identity:resend:source:'.hash_hmac('sha256', '127.0.0.1', (string) config('identity.challenge.hash_key')));
        $sender = app(FakeContactVerificationSender::class);
        $sender->deliveries = [];
    }

    public function test_correct_primary_contact_code_activates_pending_user_once(): void
    {
        Event::fake([UserContactVerified::class]);
        $email = 'verify-'.bin2hex(random_bytes(6)).'@example.test';
        $sender = app(FakeContactVerificationSender::class);

        try {
            app(RegisterUser::class)->execute(new RegisterUserData('Verification Customer', 'long-test-password', $email, null), 'verify-key-'.bin2hex(random_bytes(8)));
            $code = $sender->deliveries[0]['code'];

            $this->assertTrue(app(VerifyUserContact::class)->execute(new VerifyUserContactData($email, $code)));
            $user = User::query()->where('email', $email)->firstOrFail();
            $contact = $user->contacts()->firstOrFail();
            $this->assertSame(UserStatus::Active, $user->status);
            $this->assertNotNull($user->verified_at);
            $this->assertNotNull($contact->verified_at);
            $this->assertNotNull(DB::table('user_auth_challenges')->value('consumed_at'));
            $this->assertFalse(app(VerifyUserContact::class)->execute(new VerifyUserContactData($email, $code)));
            Event::assertDispatched(UserContactVerified::class, 1);
            Event::assertDispatched(UserContactVerified::class, static fn (UserContactVerified $event): bool => $event->publicId === $user->public_id
                && $event->contactType->value === 'EMAIL'
            );
        } finally {
            $this->deleteAccountByEmail($email);
        }
    }

    public function test_only_one_of_two_parallel_verification_requests_consumes_the_challenge(): void
    {
        $email = 'parallel-'.bin2hex(random_bytes(6)).'@example.test';
        $idempotencyKey = 'parallel-key-'.bin2hex(random_bytes(8));
        $sender = app(FakeContactVerificationSender::class);

        try {
            app(RegisterUser::class)->execute(
                new RegisterUserData('Parallel Verification Customer', 'long-test-password', $email, null),
                $idempotencyKey,
            );
            $code = $sender->deliveries[0]['code'];

            // Separate Laravel worker processes open independent MySQL connections and race on the same user lock.
            // تشغّل عمليتا Laravel منفصلتان اتصالين مستقلين بـ MySQL وتتنافسان على قفل المستخدم نفسه.
            $results = Concurrency::run([
                static fn (): bool => app(VerifyUserContact::class)->execute(new VerifyUserContactData($email, $code)),
                static fn (): bool => app(VerifyUserContact::class)->execute(new VerifyUserContactData($email, $code)),
            ], 30);

            $this->assertSame(1, count(array_filter($results, static fn (bool $result): bool => $result)));
            $this->assertSame(1, DB::table('user_auth_challenges')->whereNotNull('consumed_at')->count());
            $this->assertSame(UserStatus::Active, User::query()->where('email', $email)->firstOrFail()->status);
        } finally {
            $this->deleteAccountByEmail($email);
            DB::table('idempotency_keys')->where('operation', 'identity.register')->where('key', $idempotencyKey)->delete();
        }
    }

    public function test_wrong_code_increments_attempts_and_expired_code_is_rejected(): void
    {
        $email = 'invalid-'.bin2hex(random_bytes(6)).'@example.test';
        $sender = app(FakeContactVerificationSender::class);

        try {
            app(RegisterUser::class)->execute(new RegisterUserData('Invalid Code Customer', 'long-test-password', $email, null), 'invalid-key-'.bin2hex(random_bytes(8)));
            $badCode = str_pad((string) (((int) $sender->deliveries[0]['code'] + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);
            $this->assertFalse(app(VerifyUserContact::class)->execute(new VerifyUserContactData($email, $badCode)));
            $this->assertSame(1, (int) DB::table('user_auth_challenges')->value('attempts'));

            DB::table('user_auth_challenges')->update(['expires_at' => now()->subSecond()]);
            $this->assertFalse(app(VerifyUserContact::class)->execute(new VerifyUserContactData($email, $sender->deliveries[0]['code'])));
            $this->assertSame(UserStatus::PendingVerification, User::query()->where('email', $email)->firstOrFail()->status);
        } finally {
            $this->deleteAccountByEmail($email);
        }
    }

    public function test_exhausted_or_wrong_purpose_challenge_cannot_verify_a_contact(): void
    {
        $email = 'purpose-'.bin2hex(random_bytes(6)).'@example.test';
        $sender = app(FakeContactVerificationSender::class);

        try {
            app(RegisterUser::class)->execute(new RegisterUserData('Purpose Customer', 'long-test-password', $email, null), 'purpose-key-'.bin2hex(random_bytes(8)));
            DB::table('user_auth_challenges')->update(['purpose' => 'PASSWORD_RESET']);
            $this->assertFalse(app(VerifyUserContact::class)->execute(new VerifyUserContactData($email, $sender->deliveries[0]['code'])));
            $this->assertNull(User::query()->where('email', $email)->firstOrFail()->verified_at);

            DB::table('user_auth_challenges')->update(['purpose' => 'VERIFY_CONTACT', 'attempts' => 5]);
            $this->assertFalse(app(VerifyUserContact::class)->execute(new VerifyUserContactData($email, $sender->deliveries[0]['code'])));
            $this->assertNull(User::query()->where('email', $email)->firstOrFail()->verified_at);
        } finally {
            $this->deleteAccountByEmail($email);
        }
    }

    public function test_resend_invalidates_the_previous_code_and_hides_unknown_contacts(): void
    {
        $email = 'resend-'.bin2hex(random_bytes(6)).'@example.test';
        $sender = app(FakeContactVerificationSender::class);
        $source = '192.0.2.'.random_int(1, 254);
        RateLimiter::clear('identity:resend:source:'.hash_hmac('sha256', $source, (string) config('identity.challenge.hash_key')));

        try {
            app(RegisterUser::class)->execute(new RegisterUserData('Resend Customer', 'long-test-password', $email, null), 'resend-key-'.bin2hex(random_bytes(8)));
            $oldCode = $sender->deliveries[0]['code'];

            $this->assertTrue(app(ResendAuthChallenge::class)->execute(new ResendAuthChallengeData($email, $source))->accepted);
            $this->assertCount(2, $sender->deliveries);
            $this->assertNotSame($oldCode, $sender->deliveries[1]['code']);
            $this->assertFalse(app(VerifyUserContact::class)->execute(new VerifyUserContactData($email, $oldCode)));
            $this->assertTrue(app(VerifyUserContact::class)->execute(new VerifyUserContactData($email, $sender->deliveries[1]['code'])));

            $this->assertTrue(app(ResendAuthChallenge::class)->execute(new ResendAuthChallengeData('absent-'.bin2hex(random_bytes(5)).'@example.test', $source))->accepted);
        } finally {
            $this->deleteAccountByEmail($email);
        }
    }

    public function test_resend_is_limited_by_contact_without_revealing_account_state(): void
    {
        $email = 'limit-'.bin2hex(random_bytes(6)).'@example.test';
        $sender = app(FakeContactVerificationSender::class);
        $source = '192.0.2.'.random_int(1, 254);

        try {
            app(RegisterUser::class)->execute(new RegisterUserData('Limited Customer', 'long-test-password', $email, null), 'limit-key-'.bin2hex(random_bytes(8)));
            for ($i = 0; $i < 3; $i++) {
                $this->assertTrue(app(ResendAuthChallenge::class)->execute(new ResendAuthChallengeData($email, $source))->accepted);
            }

            $limited = app(ResendAuthChallenge::class)->execute(new ResendAuthChallengeData($email, $source));
            $this->assertFalse($limited->accepted);
            $this->assertGreaterThan(0, $limited->retryAfterSeconds);
            $this->assertTrue(app(ResendAuthChallenge::class)->execute(new ResendAuthChallengeData('unknown-'.bin2hex(random_bytes(5)).'@example.test', $source))->accepted);
        } finally {
            $this->deleteAccountByEmail($email);
        }
    }

    public function test_resend_is_also_limited_by_source_across_distinct_contacts(): void
    {
        config(['identity.resend.source_attempts' => 2]);
        $source = '192.0.2.'.random_int(1, 254);
        RateLimiter::clear('identity:resend:source:'.hash_hmac('sha256', $source, (string) config('identity.challenge.hash_key')));
        $resend = app(ResendAuthChallenge::class);

        $this->assertTrue($resend->execute(new ResendAuthChallengeData('unknown-a-'.bin2hex(random_bytes(4)).'@example.test', $source))->accepted);
        $this->assertTrue($resend->execute(new ResendAuthChallengeData('unknown-b-'.bin2hex(random_bytes(4)).'@example.test', $source))->accepted);
        $this->assertFalse($resend->execute(new ResendAuthChallengeData('unknown-c-'.bin2hex(random_bytes(4)).'@example.test', $source))->accepted);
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
        DB::table('idempotency_keys')
            ->where('operation', 'identity.register')
            ->where(function ($query): void {
                $query->where('key', 'like', 'verify-key-%')
                    ->orWhere('key', 'like', 'invalid-key-%')
                    ->orWhere('key', 'like', 'purpose-key-%')
                    ->orWhere('key', 'like', 'resend-key-%')
                    ->orWhere('key', 'like', 'limit-key-%');
            })
            ->delete();
    }
}
