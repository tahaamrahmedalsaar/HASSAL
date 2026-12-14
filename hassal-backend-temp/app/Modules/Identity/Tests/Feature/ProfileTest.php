<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Application\Actions\UpdateProfile;
use App\Modules\Identity\Application\DTOs\UpdateProfileData;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class ProfileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        config(['identity.challenge.hash_key' => 'test-identity-challenge-key-that-is-long-enough']);
        config(['idempotency.hash_key' => 'test-idempotency-key-that-is-long-enough']);
    }

    public function test_profile_update_requires_authentication(): void
    {
        $this->patchJson('/api/v1/me/profile', ['name' => 'New Name'])
            ->assertUnauthorized();

        $this->withToken('invalid-profile-token')
            ->patchJson('/api/v1/me/profile', ['name' => 'New Name'])
            ->assertUnauthorized();
    }

    public function test_authenticated_user_can_update_only_their_name(): void
    {
        $user = User::factory()->verified()->create([
            'name' => 'Original Name',
            'password_hash' => Hash::make('profile-password'),
        ]);

        try {
            $plainTextToken = $user->createToken(
                'hassal-mobile',
                ['*'],
                now()->addMinutes(30),
            )->plainTextToken;

            $originalPublicId = $user->public_id;
            $originalStatus = $user->status;
            $originalVerifiedAt = $user->verified_at;
            $originalPasswordHash = $user->password_hash;

            $response = $this->withToken($plainTextToken)
                ->patchJson('/api/v1/me/profile', [
                    'name' => '  Updated Professional Name  ',
                ])
                ->assertOk();

            $response->assertJsonPath('data.name', 'Updated Professional Name')
                ->assertJsonPath('data.public_id', $originalPublicId)
                ->assertJsonMissingPath('data.password_hash')
                ->assertJsonMissingPath('data.remember_token')
                ->assertJsonMissingPath('data.access_token');

            $fresh = $user->fresh();
            $this->assertSame('Updated Professional Name', $fresh->name);
            $this->assertSame($originalPublicId, $fresh->public_id);
            $this->assertSame($originalStatus, $fresh->status);
            $this->assertEquals($originalVerifiedAt, $fresh->verified_at);
            $this->assertSame($originalPasswordHash, $fresh->password_hash);
        } finally {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->delete();
            $user->delete();
        }
    }

    public function test_profile_name_validation_rejects_empty_overlong_and_missing_name(): void
    {
        $user = User::factory()->verified()->create(['name' => 'Original Name']);

        try {
            $plainTextToken = $user->createToken(
                'hassal-mobile',
                ['*'],
                now()->addMinutes(30),
            )->plainTextToken;

            $this->withToken($plainTextToken)
                ->patchJson('/api/v1/me/profile', [])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['name']);

            $this->withToken($plainTextToken)
                ->patchJson('/api/v1/me/profile', ['name' => ''])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['name']);

            $this->withToken($plainTextToken)
                ->patchJson('/api/v1/me/profile', ['name' => str_repeat('A', 151)])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['name']);

            $this->assertSame('Original Name', $user->fresh()->name);
        } finally {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->delete();
            $user->delete();
        }
    }

    public function test_profile_rejects_system_owned_credential_and_foreign_fields(): void
    {
        $user = User::factory()->verified()->create([
            'name' => 'Original Name',
            'status' => UserStatus::Active,
        ]);

        try {
            $plainTextToken = $user->createToken(
                'hassal-mobile',
                ['*'],
                now()->addMinutes(30),
            )->plainTextToken;

            $this->withToken($plainTextToken)
                ->patchJson('/api/v1/me/profile', [
                    'name' => 'Attempted Name',
                    'status' => 'SUSPENDED',
                    'verified_at' => now()->subDay()->toJSON(),
                    'last_login_at' => now()->toJSON(),
                    'password_hash' => 'attacker-controlled-hash',
                    'password' => 'attacker-controlled-password',
                    'public_id' => 'attacker-controlled-id',
                    'user_id' => 999,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors([
                    'status',
                    'verified_at',
                    'last_login_at',
                    'password_hash',
                    'password',
                    'public_id',
                    'user_id',
                ]);

            $fresh = $user->fresh();
            $this->assertSame('Original Name', $fresh->name);
            $this->assertSame(UserStatus::Active, $fresh->status);
            $this->assertStringNotContainsString('attacker-controlled-hash', (string) $fresh->password_hash);
        } finally {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->delete();
            $user->delete();
        }
    }

    public function test_update_profile_action_enforces_name_bounds_and_preserves_system_fields(): void
    {
        $user = User::factory()->verified()->create([
            'name' => 'Direct Original Name',
            'password_hash' => Hash::make('profile-direct-password'),
        ]);

        try {
            $publicId = $user->public_id;
            $status = $user->status;
            $verifiedAt = $user->verified_at;
            $passwordHash = $user->password_hash;
            $lastLoginAt = $user->last_login_at;

            $updated = app(UpdateProfile::class)->execute(
                $user,
                new UpdateProfileData('  Direct Updated Name  '),
            );

            $this->assertSame('Direct Updated Name', $updated->name);
            $this->assertSame($publicId, $updated->public_id);
            $this->assertSame($status, $updated->status);
            $this->assertEquals($verifiedAt, $updated->verified_at);
            $this->assertEquals($lastLoginAt, $updated->last_login_at);
            $this->assertSame($passwordHash, $updated->password_hash);
        } finally {
            $user->delete();
        }
    }
}
