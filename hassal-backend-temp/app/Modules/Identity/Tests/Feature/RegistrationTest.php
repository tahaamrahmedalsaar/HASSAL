<?php

namespace App\Modules\Identity\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.random_int(1, 254)]);
    }

    public function test_registration_requires_exactly_one_contact_and_rejects_system_owned_fields(): void
    {
        $key = 'registration-contract-'.bin2hex(random_bytes(6));
        $base = [
            'name' => 'Contract Customer',
            'password' => 'long-registration-password',
            'password_confirmation' => 'long-registration-password',
        ];

        $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/auth/register', $base)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'phone']);

        $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/auth/register', array_merge($base, [
                'email' => 'system-field@example.test',
                'status' => 'ACTIVE',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }
}
