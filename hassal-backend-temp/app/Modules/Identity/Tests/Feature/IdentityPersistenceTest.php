<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Application\Services\AuthChallengeService;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserAuthChallenge;
use App\Modules\Identity\Infrastructure\Notifications\FakeContactVerificationSender;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Integration checks for the real MySQL Identity schema.
 * اختبارات تكامل لمخطط Identity الفعلي على MySQL.
 */
class IdentityPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Identity persistence checks require the configured MySQL database.');
        }

        config(['identity.challenge.hash_key' => 'test-identity-challenge-key-that-is-long-enough']);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::connection()->transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_user_model_uses_password_hash_and_owns_contacts_and_challenges(): void
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'name' => 'Integration User',
            'email' => 'identity-'.Str::ulid().'@example.test',
            'phone_e164' => null,
            'password_hash' => 'test-password',
            'status' => UserStatus::PendingVerification,
        ]);
        $user->save();

        $contact = $user->contacts()->create([
            'type' => UserContactType::Email,
            'value' => $user->email,
            'is_primary' => true,
        ]);

        $challenge = new UserAuthChallenge;
        $challenge->forceFill([
            'user_id' => $user->id,
            'user_contact_id' => $contact->id,
            'purpose' => AuthChallengePurpose::VerifyContact,
            'token_hash' => hash('sha256', (string) Str::uuid()),
            'expires_at' => now()->addMinutes(10),
            'attempts' => 0,
            'max_attempts' => 5,
        ]);
        $challenge->save();

        $this->assertSame('password_hash', $user->getAuthPasswordName());
        $this->assertTrue(Hash::check('test-password', $user->getAuthPassword()));
        $this->assertTrue($user->contacts()->whereKey($contact->id)->exists());
        $this->assertTrue($user->challenges()->whereKey($challenge->id)->exists());
        $this->assertSame($user->id, $contact->user->id);
        $this->assertSame($contact->id, $challenge->userContact->id);
        $this->assertArrayNotHasKey('password_hash', $user->toArray());
        $this->assertArrayNotHasKey('token_hash', $challenge->toArray());
    }

    public function test_contact_foreign_key_unique_constraint_and_delete_restriction_are_enforced(): void
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'name' => 'Constraint User',
            'email' => 'constraint-'.Str::ulid().'@example.test',
            'password_hash' => 'test-password',
            'status' => UserStatus::PendingVerification,
        ]);
        $user->save();

        $contactData = [
            'user_id' => $user->id,
            'type' => 'EMAIL',
            'value' => 'unique-'.Str::ulid().'@example.test',
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        DB::table('user_contacts')->insert($contactData);

        try {
            DB::table('user_contacts')->insert($contactData);
            $this->fail('The (type, value) unique constraint accepted a duplicate contact.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        try {
            DB::table('user_contacts')->insert(array_merge($contactData, [
                'user_id' => PHP_INT_MAX,
                'value' => 'orphan-'.Str::ulid().'@example.test',
            ]));
            $this->fail('The user foreign key accepted a missing parent.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->assertTrue(Schema::hasTable('user_auth_challenges'));

        try {
            $user->delete();
            $this->fail('The user foreign key allowed deleting a user with contacts.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }
    public function test_user_status_is_active_and_verified_at_is_not_null_after_verification(): void
    {
        $user=User::factory()->verified()->make();
        $this->assertSame(UserStatus::Active,$user->status);
        $this->assertNotNull($user->verified_at);


     }
    // public function test_add_user_and_contact_and_challenge_expires_at_is_expired(): void
    // {
    //     $user=new User;
    //     $user->forceFill([
    //         'public_id' => (string) Str::ulid(),
    //         'name' => 'taha',
    //         'email' => 'taha@taha.test',
    //         'password_hash' => Hash::make('123456'),
    //         'status' => UserStatus::Active,
    //     ]);
    //     $user->save();

    //     $contact= $user->contacts()->create([
    //         'type' => UserContactType::Email,
    //         'value' => $user->email,
    //         'is_primary' => true,
    //     ]);
    //     $service = app(AuthChallengeService::class);
    //     $challenge = $user->challenges()->create([
    //         'user_id' => $user->id,
    //         'user_contact_id' => $contact->id,
    //         'purpose' => AuthChallengePurpose::VerifyContact,
    //         'token_hash' => hash('sha256', (string) Str::uuid()),
    //         'expires_at' => now()->subMinutes(20),
    //         'attempts' => 0,
    //         'max_attempts' => 5,
    //     ]);
    //     $this->assertFalse($service->consume($user, $contact, AuthChallengePurpose::VerifyContact, $challenge->expires_at->isPast() ? 'expired-code' : 'valid-code'));

    // }

    public function test_auth_challenge_is_hashed_and_can_be_consumed_only_once(): void
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'name' => 'Challenge User',
            'email' => 'challenge-'.Str::ulid().'@example.test',
            'password_hash' => 'test-password',
            'status' => UserStatus::PendingVerification,
        ]);
        $user->save();

        $contact = $user->contacts()->create([
            'type' => UserContactType::Email,
            'value' => $user->email,
            'is_primary' => true,
        ]);

        // Commit the fixture first so issue() can demonstrate post-commit delivery without test-transaction nesting.
        // نعتمد بيانات الاختبار أولاً كي يختبر issue() الإرسال بعد الاعتماد دون معاملة اختبار متداخلة.
        DB::commit();
        try {
            $sender = app(FakeContactVerificationSender::class);
            $sender->deliveries = [];
            $service = app(AuthChallengeService::class);
            $challenge = $service->issue($user, $contact, AuthChallengePurpose::VerifyContact);
            $plainTextCode = $sender->deliveries[0]['code'];

            $this->assertSame(64, strlen($challenge->token_hash));
            $this->assertNotSame($plainTextCode, $challenge->token_hash);
            $this->assertTrue($service->consume($user, $contact, AuthChallengePurpose::VerifyContact, $plainTextCode));
            $this->assertFalse($service->consume($user, $contact, AuthChallengePurpose::VerifyContact, $plainTextCode));

            try {
                DB::table('user_auth_challenges')->insert([
                    'user_id' => $user->id,
                    'user_contact_id' => $contact->id,
                    'purpose' => AuthChallengePurpose::VerifyContact->value,
                    'token_hash' => $challenge->token_hash,
                    'expires_at' => now()->addMinutes(10),
                    'attempts' => 0,
                    'max_attempts' => 5,
                    'created_at' => now(),
                ]);
                $this->fail('The unique token_hash constraint accepted a duplicate challenge.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        } finally {
            DB::table('user_auth_challenges')->where('user_id', $user->id)->delete();
            DB::table('user_contacts')->where('user_id', $user->id)->delete();
            DB::table('users')->where('id', $user->id)->delete();
        }
    }

    public function test_public_id_email_and_phone_unique_constraints_are_enforced(): void
    {
        $publicId = (string) Str::ulid();
        $email = 'unique-'.Str::ulid().'@example.test';
        $phone = '+967771234567';

        DB::table('users')->insert([
            'public_id' => $publicId,
            'name' => 'Unique User',
            'email' => $email,
            'phone_e164' => $phone,
            'password_hash' => Hash::make('test-password'),
            'status' => UserStatus::PendingVerification->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $duplicates = [
            ['public_id' => $publicId, 'email' => 'different-'.Str::ulid().'@example.test', 'phone_e164' => null],
            ['public_id' => (string) Str::ulid(), 'email' => $email, 'phone_e164' => null],
            ['public_id' => (string) Str::ulid(), 'email' => 'different-'.Str::ulid().'@example.test', 'phone_e164' => $phone],
        ];

        foreach ($duplicates as $duplicate) {
            try {
                DB::table('users')->insert(array_merge($duplicate, [
                    'name' => 'Duplicate User',
                    'password_hash' => Hash::make('test-password'),
                    'status' => UserStatus::PendingVerification->value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
                $this->fail('A users unique constraint accepted a duplicate value.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
    }
}
