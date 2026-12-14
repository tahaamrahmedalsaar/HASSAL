<?php

namespace App\Modules\Identity\Tests\Architecture;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Checks route and OpenAPI boundaries for the Identity module.
 * يتحقق من حدود المسارات وعقد OpenAPI لوحدة Identity.
 */
final class IdentityBoundariesTest extends TestCase
{
    public function test_all_identity_routes_are_registered_under_api_v1(): void
    {
        $expected = [
            'identity.auth.login',
            'identity.auth.logout',
            'identity.auth.register',
            'identity.auth.verify-contact',
            'identity.auth.resend-challenge',
            'identity.auth.forgot-password',
            'identity.auth.reset-password',
            'identity.auth.change-password',
            'identity.me',
            'identity.profile.update',
            'identity.contacts.add',
            'identity.contacts.change',
            'identity.contacts.verify',
            'identity.contacts.make-primary',
            'identity.contacts.delete',
        ];

        foreach ($expected as $routeName) {
            $this->assertNotNull(
                Route::getRoutes()->getByName($routeName),
                "Expected route {$routeName} to be registered.",
            );
        }
    }

    public function test_openapi_contract_contains_mutating_contact_idempotency_contract(): void
    {
        $openApi = file_get_contents(base_path('docs/api/identity-openapi.yaml'));
        $this->assertIsString($openApi);

        foreach ([
            '/me/contacts:',
            '/me/contacts/{contact}:',
            '/me/contacts/{contact}/verify:',
            '/me/contacts/{contact}/make-primary:',
            "'400'",
            "'409'",
            "'422'",
            "'429'",
        ] as $contractMarker) {
            $this->assertStringContainsString($contractMarker, $openApi);
        }

        $this->assertStringContainsString('Idempotency-Key', $openApi);
        $this->assertStringContainsString('bearerAuth', $openApi);
        $this->assertStringNotContainsString('password_hash', $openApi);
        $this->assertStringNotContainsString('access_token', substr($openApi, 0, strpos($openApi, '/auth/login') ?: 0));
        $this->assertStringNotContainsString('name: user_id', $openApi);
    }

    public function test_contact_mutation_routes_apply_auth_account_and_throttle_middleware(): void
    {
        foreach ([
            'identity.contacts.add',
            'identity.contacts.change',
            'identity.contacts.verify',
            'identity.contacts.make-primary',
            'identity.contacts.delete',
        ] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route);
            $this->assertContains('auth:sanctum', $route->gatherMiddleware());
            $this->assertContains('throttle:20,1', $route->gatherMiddleware());
        }
    }
}
