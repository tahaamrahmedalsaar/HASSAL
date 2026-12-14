<?php

namespace App\Modules\Identity\Tests\Unit;

use App\Modules\Identity\Application\Services\AuthChallengeService;
use App\Modules\Identity\Domain\Contracts\ContactVerificationSender;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Exceptions\InvalidAuthChallenge;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserContact;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthChallengeServiceTest extends TestCase
{
    public function test_invalid_challenge_factory_methods_keep_state_specific_messages(): void
    {
        $this->assertStringContainsString('missing', InvalidAuthChallenge::missing()->getMessage());
        $this->assertStringContainsString('expired', InvalidAuthChallenge::expired()->getMessage());
        $this->assertStringContainsString('attempts', InvalidAuthChallenge::exhausted()->getMessage());
    }

    public function test_channel_readiness_is_delegated_to_the_configured_sender(): void
    {
        $sender = \Mockery::mock(ContactVerificationSender::class);
        $sender->shouldReceive('supports')->once()->with(UserContactType::Email)->andReturnTrue();
        $service = new AuthChallengeService($sender);

        $this->assertTrue($service->supports(UserContactType::Email));
    }

    public function test_issue_rejects_a_contact_owned_by_another_user_before_database_access(): void
    {
        $sender = \Mockery::mock(ContactVerificationSender::class);
        $sender->shouldNotReceive('send');
        $service = new AuthChallengeService($sender);
        $user = new User;
        $user->forceFill(['id' => 41]);
        $contact = new UserContact;
        $contact->forceFill(['id' => 72, 'user_id' => 42]);

        $this->expectException(InvalidArgumentException::class);
        $service->issue($user, $contact, AuthChallengePurpose::VerifyContact);
    }

    public function test_consume_rejects_cross_account_contacts_before_database_access(): void
    {
        $service = new AuthChallengeService(\Mockery::mock(ContactVerificationSender::class));
        $user = new User;
        $user->forceFill(['id' => 51]);
        $contact = new UserContact;
        $contact->forceFill(['id' => 82, 'user_id' => 52]);

        $this->expectException(InvalidArgumentException::class);
        $service->consume(
            $user,
            $contact,
            AuthChallengePurpose::VerifyContact,
            '123456',
        );
    }
}
