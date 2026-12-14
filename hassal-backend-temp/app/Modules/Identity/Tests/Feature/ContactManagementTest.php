<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Application\Actions\AddUserContact;
use App\Modules\Identity\Application\Actions\SetPrimaryUserContact;
use App\Modules\Identity\Application\DTOs\AddUserContactData;
use App\Modules\Identity\Application\DTOs\SetPrimaryContactData;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserContact;
use App\Modules\Identity\Infrastructure\Notifications\FakeContactVerificationSender;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Exercises ownership, verification, primary, change, and deletion flows.
 * يختبر ملكية جهات الاتصال والتحقق والتعيين والتغيير والحذف.
 */
final class ContactManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        config(['identity.challenge.hash_key' => 'test-identity-challenge-key-that-is-long-enough']);
        config(['idempotency.hash_key' => 'test-idempotency-key-that-is-long-enough']);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.44']);
        $this->withHeader('Idempotency-Key', 'contact-mgmt-'.bin2hex(random_bytes(16)));
        app(FakeContactVerificationSender::class)->deliveries = [];
        $this->cleanupSyntheticUsers();
        DB::table('idempotency_keys')
            ->where('operation', 'like', 'identity.contact.%')
            ->delete();
    }

    public function test_add_contact_creates_unverified_secondary_and_change_challenge(): void
    {
        $user = $this->createActiveUser();
        $token = $this->issueToken($user);

        try {
            $this->withToken($token)
                ->postJson('/api/v1/me/contacts', [
                    'value' => 'new-contact@example.test',
                ])
                ->assertAccepted();

            $contact = UserContact::query()
                ->where('user_id', $user->getKey())
                ->where('value', 'new-contact@example.test')
                ->firstOrFail();

            $this->assertFalse($contact->is_primary);
            $this->assertNull($contact->verified_at);
            $this->assertSame('CHANGE_CONTACT', DB::table('user_auth_challenges')
                ->where('user_contact_id', $contact->getKey())
                ->value('purpose'));
        } finally {
            $this->deleteUser($user);
        }
    }

    public function test_duplicate_contact_is_rejected_by_application_and_database_unique_rule(): void
    {
        $user = $this->createActiveUser();
        $token = $this->issueToken($user);
        $duplicate = 'duplicate-contact@example.test';

        try {
            $this->withToken($token)
                ->postJson('/api/v1/me/contacts', ['value' => $duplicate])
                ->assertAccepted();

            $this->withToken($token)
                ->postJson('/api/v1/me/contacts', ['value' => $duplicate])
                ->assertAccepted();

            $this->assertSame(1, UserContact::query()
                ->where('type', UserContactType::Email->value)
                ->where('value', $duplicate)
                ->count());
        } finally {
            $this->deleteUser($user);
        }
    }

    public function test_idempotency_replay_isolated_to_same_payload(): void
    {
        $user = $this->createActiveUser();
        $token = $this->issueToken($user);
        $key = 'contact-replay-'.bin2hex(random_bytes(8));

        try {
            $this->withToken($token)
                ->withHeader('Idempotency-Key', $key)
                ->postJson('/api/v1/me/contacts', ['value' => 'idem-contact@example.test'])
                ->assertAccepted();

            $this->withToken($token)
                ->withHeader('Idempotency-Key', $key)
                ->postJson('/api/v1/me/contacts', ['value' => 'idem-contact@example.test'])
                ->assertAccepted();

            $this->assertSame(1, UserContact::query()
                ->where('user_id', $user->getKey())
                ->where('value', 'idem-contact@example.test')
                ->count());
            $this->assertSame(1, DB::table('user_auth_challenges')
                ->where('purpose', 'CHANGE_CONTACT')
                ->whereIn('user_contact_id', function ($query) use ($user): void {
                    $query->select('id')->from('user_contacts')
                        ->where('user_id', $user->getKey())
                        ->where('value', 'idem-contact@example.test');
                })
                ->count());

            $this->withToken($token)
                ->withHeader('Idempotency-Key', $key)
                ->postJson('/api/v1/me/contacts', ['value' => 'different-contact@example.test'])
                ->assertStatus(409)
                ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');
        } finally {
            $this->deleteUser($user);
        }
    }

    public function test_verified_secondary_can_become_primary_and_syncs_users_login_fields(): void
    {
        $user = $this->createActiveUser();
        $token = $this->issueToken($user);

        try {
            $secondary = $user->contacts()->create([
                'type' => UserContactType::Email,
                'value' => 'secondary@example.test',
                'is_primary' => false,
                'verified_at' => now(),
            ]);

            $this->withToken($token)
                ->postJson('/api/v1/me/contacts/'.$secondary->getKey().'/make-primary')
                ->assertOk();

            $this->assertSame('secondary@example.test', $user->fresh()->email);
            $this->assertNotNull($user->fresh()->verified_at);
            $this->assertFalse((bool) $user->contacts()->where('is_primary', true)->where('id', '!=', $secondary->getKey())->exists());
            $this->assertTrue((bool) $secondary->fresh()->is_primary);
        } finally {
            $this->deleteUser($user);
        }
    }

    public function test_unverified_contact_cannot_be_primary(): void
    {
        $user = $this->createActiveUser();
        $token = $this->issueToken($user);

        try {
            $secondary = $user->contacts()->create([
                'type' => UserContactType::Email,
                'value' => 'unverified-primary@example.test',
                'is_primary' => false,
                'verified_at' => null,
            ]);

            $this->withToken($token)
                ->postJson('/api/v1/me/contacts/'.$secondary->getKey().'/make-primary')
                ->assertUnprocessable();

            $this->assertFalse((bool) $secondary->fresh()->is_primary);
        } finally {
            $this->deleteUser($user);
        }
    }

    public function test_change_clears_verification_and_verify_code_marks_new_value_verified(): void
    {
        $user = $this->createActiveUser();
        $token = $this->issueToken($user);

        try {
            $secondary = $user->contacts()->create([
                'type' => UserContactType::Email,
                'value' => 'before-change@example.test',
                'is_primary' => false,
                'verified_at' => now(),
            ]);

            $this->withToken($token)
                ->patchJson('/api/v1/me/contacts/'.$secondary->getKey(), [
                    'value' => 'after-change@example.test',
                ])
                ->assertOk();

            $secondary->refresh();
            $this->assertSame('after-change@example.test', $secondary->value);
            $this->assertNull($secondary->verified_at);

            $challenge = DB::table('user_auth_challenges')
                ->where('user_contact_id', $secondary->getKey())
                ->where('purpose', 'CHANGE_CONTACT')
                ->orderByDesc('id')
                ->first();
            $this->assertNotNull($challenge);

            $sender = app(FakeContactVerificationSender::class);
            $code = collect($sender->deliveries)->last()['code'];

            $this->withToken($token)
                ->postJson('/api/v1/me/contacts/'.$secondary->getKey().'/verify', [
                    'code' => $code,
                ])
                ->assertOk();

            $this->assertNotNull($secondary->fresh()->verified_at);
        } finally {
            $this->deleteUser($user);
        }
    }

    public function test_primary_contact_cannot_be_deleted_and_secondary_deletion_handles_challenges(): void
    {
        $user = $this->createActiveUser();
        $token = $this->issueToken($user);

        try {
            $primary = $user->contacts()->where('is_primary', true)->firstOrFail();

            $this->withToken($token)
                ->withHeader('Idempotency-Key', 'delete-primary-'.bin2hex(random_bytes(8)))
                ->deleteJson('/api/v1/me/contacts/'.$primary->getKey())
                ->assertUnprocessable();

            $secondary = $user->contacts()->create([
                'type' => UserContactType::Email,
                'value' => 'delete-secondary@example.test',
                'is_primary' => false,
                'verified_at' => now(),
            ]);

            $activeChallenge = DB::table('user_auth_challenges')->insertGetId([
                'user_id' => $user->getKey(),
                'user_contact_id' => $secondary->getKey(),
                'purpose' => 'CHANGE_CONTACT',
                'token_hash' => str_repeat('a', 64),
                'expires_at' => now()->addMinutes(10),
                'consumed_at' => null,
                'attempts' => 0,
                'max_attempts' => 5,
                'created_at' => now(),
            ]);

            $this->withToken($token)
                ->withHeader('Idempotency-Key', 'delete-secondary-'.bin2hex(random_bytes(8)))
                ->deleteJson('/api/v1/me/contacts/'.$secondary->getKey())
                ->assertOk();

            $this->assertDatabaseMissing('user_contacts', ['id' => $secondary->getKey()]);
            $active = DB::table('user_auth_challenges')->where('id', $activeChallenge)->first();
            $this->assertNotNull($active->consumed_at);
            $this->assertNull($active->user_contact_id);
        } finally {
            $this->deleteUser($user);
        }
    }

    public function test_contact_operations_reject_idor_for_another_user(): void
    {
        $owner = $this->createActiveUser();
        $other = $this->createActiveUser();
        $token = $this->issueToken($owner);

        try {
            $otherContact = $other->contacts()->where('is_primary', true)->firstOrFail();

            $this->withToken($token)
                ->patchJson('/api/v1/me/contacts/'.$otherContact->getKey(), [
                    'value' => 'stolen@example.test',
                ])
                ->assertUnprocessable();

            $this->withToken($token)
                ->postJson('/api/v1/me/contacts/'.$otherContact->getKey().'/make-primary')
                ->assertUnprocessable();

            $this->withToken($token)
                ->deleteJson('/api/v1/me/contacts/'.$otherContact->getKey())
                ->assertUnprocessable();

            $this->assertDatabaseHas('user_contacts', [
                'id' => $otherContact->getKey(),
                'value' => $otherContact->value,
            ]);
        } finally {
            $this->deleteUser($owner);
            $this->deleteUser($other);
        }
    }

    public function test_primary_contact_value_change_clears_primary_until_verification(): void
    {
        $user = $this->createActiveUser();
        $token = $this->issueToken($user);

        try {
            $primary = $user->contacts()->where('is_primary', true)->firstOrFail();
            $this->withToken($token)
                ->patchJson('/api/v1/me/contacts/'.$primary->getKey(), [
                    'value' => 'new-primary@example.test',
                ])
                ->assertOk();

            $freshPrimary = $primary->fresh();
            $this->assertSame('new-primary@example.test', $freshPrimary->value);
            $this->assertNull($freshPrimary->verified_at);
            $this->assertFalse((bool) $freshPrimary->is_primary);
            $this->assertNull($user->fresh()->email);
            $this->assertNull($user->fresh()->verified_at);

            $sender = app(FakeContactVerificationSender::class);
            $code = collect($sender->deliveries)->last()['code'];

            $this->withToken($token)
                ->postJson('/api/v1/me/contacts/'.$primary->getKey().'/verify', [
                    'code' => $code,
                ])
                ->assertOk();

            $this->assertTrue((bool) $primary->fresh()->is_primary);
            $this->assertNotNull($primary->fresh()->verified_at);
            $this->assertSame('new-primary@example.test', $user->fresh()->email);
            $this->assertNotNull($user->fresh()->verified_at);
        } finally {
            $this->deleteUser($user);
        }
    }

    public function test_delete_detaches_active_expired_and_consumed_challenges(): void
    {
        $user = $this->createActiveUser();
        $token = $this->issueToken($user);

        try {
            $active = $user->contacts()->create([
                'type' => UserContactType::Email,
                'value' => 'delete-active@example.test',
                'is_primary' => false,
                'verified_at' => now(),
            ]);
            $expired = $user->contacts()->create([
                'type' => UserContactType::Email,
                'value' => 'delete-expired@example.test',
                'is_primary' => false,
                'verified_at' => now(),
            ]);
            $consumed = $user->contacts()->create([
                'type' => UserContactType::Email,
                'value' => 'delete-consumed@example.test',
                'is_primary' => false,
                'verified_at' => now(),
            ]);

            $activeChallenge = $this->insertChallenge($user, $active, null, now()->addMinutes(10));
            $expiredChallenge = $this->insertChallenge($user, $expired, null, now()->subMinute());
            $consumedChallenge = $this->insertChallenge($user, $consumed, now()->subMinute(), now()->addMinutes(10));

            $this->withToken($token)
                ->withHeader('Idempotency-Key', 'delete-active-'.bin2hex(random_bytes(8)))
                ->deleteJson('/api/v1/me/contacts/'.$active->getKey())
                ->assertOk();
            $this->withToken($token)
                ->withHeader('Idempotency-Key', 'delete-expired-'.bin2hex(random_bytes(8)))
                ->deleteJson('/api/v1/me/contacts/'.$expired->getKey())
                ->assertOk();
            $this->withToken($token)
                ->withHeader('Idempotency-Key', 'delete-consumed-'.bin2hex(random_bytes(8)))
                ->deleteJson('/api/v1/me/contacts/'.$consumed->getKey())
                ->assertOk();

            $activeRow = DB::table('user_auth_challenges')->where('id', $activeChallenge)->first();
            $expiredRow = DB::table('user_auth_challenges')->where('id', $expiredChallenge)->first();
            $consumedRow = DB::table('user_auth_challenges')->where('id', $consumedChallenge)->first();

            $this->assertNotNull($activeRow->consumed_at);
            $this->assertNull($activeRow->user_contact_id);
            $this->assertNull($expiredRow->user_contact_id);
            $this->assertNull($expiredRow->consumed_at);
            $this->assertNull($consumedRow->user_contact_id);
            $this->assertNotNull($consumedRow->consumed_at);
        } finally {
            $this->deleteUser($user);
        }
    }

    public function test_concurrent_duplicate_add_has_only_one_success(): void
    {
        $user = $this->createActiveUser();
        $value = 'concurrent-contact-'.bin2hex(random_bytes(5)).'@example.test';
        $userId = $user->getKey();
        $idempotencyKey = 'concurrent-add-'.bin2hex(random_bytes(8));

        try {
            $results = Concurrency::run([
                fn (): bool => app(AddUserContact::class)->execute(
                    User::query()->whereKey($userId)->firstOrFail(),
                    new AddUserContactData($value),
                    $idempotencyKey,
                ),
                fn (): bool => app(AddUserContact::class)->execute(
                    User::query()->whereKey($userId)->firstOrFail(),
                    new AddUserContactData($value),
                    $idempotencyKey,
                ),
            ], 30);

            $this->assertSame(1, count(array_filter($results, static fn (bool $result): bool => $result)));
            $this->assertSame(1, UserContact::query()
                ->where('type', UserContactType::Email->value)
                ->where('value', $value)
                ->count());
        } finally {
            $this->deleteUser($user);
        }
    }

    public function test_concurrent_primary_assignment_never_creates_multiple_primary_contacts(): void
    {
        $user = $this->createActiveUser();
        DB::table('user_auth_challenges')
            ->whereIn('user_contact_id', function ($query): void {
                $query->select('id')->from('user_contacts')->whereIn('value', [
                    'concurrent-primary-b@example.test',
                    'concurrent-primary-c@example.test',
                ]);
            })
            ->delete();
        DB::table('user_contacts')
            ->whereIn('value', [
                'concurrent-primary-b@example.test',
                'concurrent-primary-c@example.test',
            ])
            ->delete();
        $suffix = bin2hex(random_bytes(5));
        $secondValue = 'concurrent-primary-b-'.$suffix.'@example.test';
        $thirdValue = 'concurrent-primary-c-'.$suffix.'@example.test';
        $second = $user->contacts()->create([
            'type' => UserContactType::Email,
            'value' => $secondValue,
            'is_primary' => false,
            'verified_at' => now(),
        ]);
        $third = $user->contacts()->create([
            'type' => UserContactType::Email,
            'value' => $thirdValue,
            'is_primary' => false,
            'verified_at' => now(),
        ]);
        $userId = $user->getKey();
        $secondId = $second->getKey();
        $thirdId = $third->getKey();
        $idempotencyKey = 'concurrent-primary-'.bin2hex(random_bytes(8));

        try {
            $results = Concurrency::run([
                fn (): bool => app(SetPrimaryUserContact::class)->execute(
                    User::query()->whereKey($userId)->firstOrFail(),
                    new SetPrimaryContactData($secondId),
                    $idempotencyKey,
                ),
                fn (): bool => app(SetPrimaryUserContact::class)->execute(
                    User::query()->whereKey($userId)->firstOrFail(),
                    new SetPrimaryContactData($secondId),
                    $idempotencyKey,
                ),
            ], 30);

            $this->assertContains(true, $results);
            $this->assertSame(1, $user->contacts()->where('is_primary', true)->count());
            $this->assertGreaterThanOrEqual(1, $user->contacts()->where('is_primary', true)->count());
        } finally {
            $this->deleteUser($user);
        }
    }

    private function cleanupSyntheticUsers(): void
    {
        $userIds = User::query()
            ->where('email', 'like', 'contact-management-%')
            ->pluck('id');

        if ($userIds->isEmpty()) {
            return;
        }

        DB::table('user_auth_challenges')
            ->whereIn('user_id', $userIds)
            ->delete();
        DB::table('user_contacts')
            ->whereIn('user_id', $userIds)
            ->delete();
        User::query()->whereIn('id', $userIds)->delete();
    }

    private function insertChallenge(
        User $user,
        UserContact $contact,
        ?Carbon $consumedAt,
        Carbon $expiresAt,
    ): int {
        return (int) DB::table('user_auth_challenges')->insertGetId([
            'user_id' => $user->getKey(),
            'user_contact_id' => $contact->getKey(),
            'purpose' => 'CHANGE_CONTACT',
            'token_hash' => bin2hex(random_bytes(32)),
            'expires_at' => $expiresAt,
            'consumed_at' => $consumedAt,
            'attempts' => 0,
            'max_attempts' => 5,
            'created_at' => now(),
        ]);
    }

    private function createActiveUser(): User
    {
        $email = 'contact-management-'.bin2hex(random_bytes(6)).'@example.test';
        $user = User::factory()->verified()->create([
            'email' => $email,
            'phone_e164' => null,
            'password_hash' => Hash::make('contact-password'),
        ]);
        $user->contacts()->create([
            'type' => UserContactType::Email,
            'value' => $email,
            'is_primary' => true,
            'verified_at' => now(),
        ]);

        return $user;
    }

    private function issueToken(User $user): string
    {
        return $user->createToken(
            'hassal-mobile',
            ['*'],
            now()->addMinutes((int) config('sanctum.expiration')),
        )->plainTextToken;
    }

    private function deleteUser(User $user): void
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
