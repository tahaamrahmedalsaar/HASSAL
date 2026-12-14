<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Application\Actions\RegisterUser;
use App\Modules\Identity\Application\DTOs\RegisterUserData;
use App\Modules\Identity\Domain\Contracts\ContactVerificationSender;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Events\UserRegistered;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Infrastructure\Notifications\FakeContactVerificationSender;
use App\Modules\Shared\Domain\Idempotency\IdempotencyKeyReuseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegisterUserActionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        DB::beginTransaction();
        config(['idempotency.hash_key' => 'test-idempotency-key-that-is-long-enough']);
        config(['identity.challenge.hash_key' => 'test-identity-challenge-key-that-is-long-enough']);
        DB::table('idempotency_keys')->delete();
    }

    protected function tearDown(): void
    {
        if (DB::connection()->transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_registration_creates_one_pending_user_and_normalized_primary_contact(): void
    {
        $result = app(RegisterUser::class)->execute(
            new RegisterUserData('Yemeni Customer', 'long-test-password', null, '0771234567'),
            'registration-action-key-0001',
        );

        $this->assertSame(202, $result->responseCode);
        $this->assertSame(1, User::query()->count());
        $user = User::query()->firstOrFail();
        $contact = $user->contacts()->firstOrFail();
        $this->assertSame(UserStatus::PendingVerification, $user->status);
        $this->assertNull($user->verified_at);
        $this->assertTrue(Hash::check('long-test-password', $user->password_hash));
        $this->assertSame('+967771234567', $user->phone_e164);
        $this->assertSame('PHONE', $contact->type->value);
        $this->assertSame('+967771234567', $contact->value);
        $this->assertTrue($contact->is_primary);
        $this->assertNull($contact->verified_at);
        $this->assertSame(1, DB::table('user_auth_challenges')->count());
        $this->assertSame('VERIFY_CONTACT', DB::table('user_auth_challenges')->value('purpose'));
        $this->assertNotNull(DB::table('user_auth_challenges')->value('token_hash'));
    }

    public function test_registration_sends_challenge_only_after_commit_and_only_once_for_a_replay(): void
    {
        Event::fake([UserRegistered::class]);
        $sender = app(ContactVerificationSender::class);
        $this->assertInstanceOf(FakeContactVerificationSender::class, $sender);
        $sender->deliveries = [];

        $data = new RegisterUserData('After Commit Customer', 'long-test-password', 'after-commit@example.test', null);
        $action = app(RegisterUser::class);

        try {
            $action->execute($data, 'registration-after-commit-key-01');

            // Delivery must wait until the outer registration and idempotency transaction commits.
            // يجب أن ينتظر الإرسال اعتماد المعاملة الخارجية للتسجيل وIdempotency.
            $this->assertCount(0, $sender->deliveries);

            DB::commit();

            Event::assertDispatched(UserRegistered::class, 1);
            Event::assertDispatched(UserRegistered::class, static fn (UserRegistered $event): bool => $event->publicId === (string) User::query()->where('email', 'after-commit@example.test')->value('public_id')
            );

            $replay = $action->execute($data, 'registration-after-commit-key-01');

            $this->assertTrue($replay->replayed);
            $this->assertCount(1, $sender->deliveries);
            $this->assertSame('VERIFY_CONTACT', $sender->deliveries[0]['purpose']);

            $challenge = DB::table('user_auth_challenges')->first();
            $this->assertNotSame($sender->deliveries[0]['code'], $challenge->token_hash);
            $this->assertSame(1, DB::table('user_auth_challenges')->count());
        } finally {
            if (DB::connection()->transactionLevel() > 0) {
                DB::rollBack();
            }

            $userId = DB::table('users')->where('email', 'after-commit@example.test')->value('id');
            if ($userId !== null) {
                $contactIds = DB::table('user_contacts')->where('user_id', $userId)->pluck('id');
                DB::table('user_auth_challenges')->where('user_id', $userId)->delete();
                DB::table('user_contacts')->whereIn('id', $contactIds)->delete();
                DB::table('users')->where('id', $userId)->delete();
            }

            DB::table('idempotency_keys')
                ->where('operation', 'identity.register')
                ->where('key', 'registration-after-commit-key-01')
                ->delete();
        }
    }

    public function test_repeated_request_replays_without_duplicate_records_or_password_disclosure(): void
    {
        $action = app(RegisterUser::class);
        $data = new RegisterUserData('Email Customer', 'long-test-password', 'Person@Example.Test', null);
        $first = $action->execute($data, 'registration-replay-key-0001');
        $replay = $action->execute($data, 'registration-replay-key-0001');

        $this->assertTrue($replay->replayed);
        $this->assertSame($first->responseJson, $replay->responseJson);
        $this->assertSame(1, User::query()->count());
        $this->assertSame(1, DB::table('user_contacts')->count());
        $this->assertSame(1, DB::table('idempotency_keys')->count());
        $this->assertSame('person@example.test', User::query()->firstOrFail()->email);
        $this->assertStringNotContainsString('long-test-password', (string) DB::table('idempotency_keys')->value('response_json'));
        $this->assertStringNotContainsString('long-test-password', (string) DB::table('idempotency_keys')->value('request_hash'));
    }

    public function test_existing_contact_returns_a_generic_response_without_creating_another_account(): void
    {
        app(RegisterUser::class)->execute(
            new RegisterUserData('First Customer', 'first-test-password', 'same@example.test', null),
            'first-account-key-00001',
        );
        $result = app(RegisterUser::class)->execute(
            new RegisterUserData('Second Customer', 'second-test-password', 'same@example.test', null),
            'second-account-key-0001',
        );

        $this->assertSame(202, $result->responseCode);
        $this->assertSame(1, User::query()->count());
        $this->assertSame(1, DB::table('user_contacts')->count());
    }

    public function test_registration_does_not_create_an_unverifiable_account_when_its_channel_is_unavailable(): void
    {
        $sender = \Mockery::mock(ContactVerificationSender::class);
        $sender->shouldReceive('supports')->once()->with(UserContactType::Email)->andReturnFalse();
        $sender->shouldNotReceive('send');
        $this->app->instance(ContactVerificationSender::class, $sender);

        $result = app(RegisterUser::class)->execute(
            new RegisterUserData('Unavailable Channel', 'long-test-password', 'no-mailer@example.test', null),
            'registration-no-channel-key-01',
        );

        $this->assertSame(202, $result->responseCode);
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, DB::table('user_contacts')->count());
        $this->assertSame(0, DB::table('user_auth_challenges')->count());
    }

    public function test_same_key_with_changed_registration_data_is_rejected(): void
    {
        $action = app(RegisterUser::class);
        $action->execute(new RegisterUserData('Customer', 'first-test-password', 'same-key@example.test', null), 'registration-payload-key-1');

        $this->expectException(IdempotencyKeyReuseException::class);
        $action->execute(new RegisterUserData('Customer', 'changed-test-password', 'same-key@example.test', null), 'registration-payload-key-1');
    }
}
