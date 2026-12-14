<?php

namespace App\Modules\Identity\Tests\Feature;

use App\Modules\Identity\Presentation\Http\Requests\LoginRequest;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Covers the login request contract without invoking login application logic.
 * يغطي عقد طلب الدخول دون استدعاء منطق الدخول في طبقة التطبيق.
 */
final class LoginRequestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // This test-only route exercises FormRequest resolution without adding a production endpoint.
        // يختبر هذا المسار المؤقت تهيئة FormRequest دون إضافة واجهة إنتاجية.
        Route::post('/_tests/identity/login-request', static function (LoginRequest $request) {
            return response()->noContent();
        });
    }

    public function test_valid_identifier_and_password_pass_validation(): void
    {
        $this->postJson('/_tests/identity/login-request', [
            'identifier' => 'person@example.test',
            'password' => 'any-supported-password',
        ])->assertNoContent();
    }

    public function test_identifier_and_password_are_required(): void
    {
        $this->postJson('/_tests/identity/login-request', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['identifier', 'password']);

        $this->postJson('/_tests/identity/login-request', ['identifier' => 'person@example.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->postJson('/_tests/identity/login-request', ['password' => 'supported-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['identifier']);
    }

    public function test_identifier_and_password_must_be_strings(): void
    {
        $this->postJson('/_tests/identity/login-request', [
            'identifier' => ['person@example.test'],
            'password' => ['supported-password'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['identifier', 'password']);
    }

    public function test_identifier_and_password_cannot_exceed_their_limits(): void
    {
        $this->postJson('/_tests/identity/login-request', [
            'identifier' => str_repeat('a', 513),
            'password' => str_repeat('a', 73),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['identifier', 'password']);
    }

    public function test_unapproved_fields_are_rejected(): void
    {
        $this->postJson('/_tests/identity/login-request', [
            'identifier' => 'person@example.test',
            'password' => 'supported-password',
            'user_id' => 1,
            'status' => 'ACTIVE',
            'device_name' => 'unapproved-device-field',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'status', 'device_name']);
    }
}
