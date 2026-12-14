<?php

namespace App\Modules\Identity\Tests\Unit;

use App\Modules\Identity\Domain\Contracts\SmsGateway;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Models\UserContact;
use App\Modules\Identity\Infrastructure\Notifications\LaravelContactVerificationSender;
use App\Modules\Identity\Infrastructure\Notifications\Notifications\VerifyContactNotification;
use Illuminate\Support\Facades\Notification;
use LogicException;
use Mockery;
use Tests\TestCase;

final class ContactVerificationSenderTest extends TestCase
{
    public function test_email_challenge_is_routed_to_the_stored_email_without_using_the_log_mailer(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);

        $contact = $this->contact(UserContactType::Email, 'customer@example.test');

        $sender = new LaravelContactVerificationSender;
        $this->assertTrue($sender->supports(UserContactType::Email));

        $sender->send(
            $contact,
            '042781',
            AuthChallengePurpose::VerifyContact,
        );

        Notification::assertSentOnDemand(VerifyContactNotification::class, function (
            VerifyContactNotification $notification,
            array $channels,
            object $notifiable,
        ): bool {
            $mail = $notification->toMail($notifiable);

            return $channels === ['mail']
                && $notifiable->routes['mail'] === 'customer@example.test'
                && in_array('رمز التحقق / Verification code: 042781', $mail->introLines, true);
        });
    }

    public function test_email_challenge_refuses_laravels_log_and_array_mailers(): void
    {
        Notification::fake();

        $unsafeConfigurations = [
            ['default' => 'log', 'fallbacks' => []],
            ['default' => 'array', 'fallbacks' => []],
            ['default' => 'failover', 'fallbacks' => ['smtp', 'log']],
        ];

        foreach ($unsafeConfigurations as $configuration) {
            config([
                'mail.default' => $configuration['default'],
                'mail.mailers.failover.mailers' => $configuration['fallbacks'],
            ]);

            try {
                (new LaravelContactVerificationSender)->send(
                    $this->contact(UserContactType::Email, 'customer@example.test'),
                    '042781',
                    AuthChallengePurpose::VerifyContact,
                );
                $this->fail("The {$configuration['default']} mail transport must not receive a verification code.");
            } catch (LogicException $exception) {
                $this->assertStringContainsString('non-logging email transport', $exception->getMessage());
            }

            $this->assertFalse((new LaravelContactVerificationSender)->supports(UserContactType::Email));
        }

        Notification::assertNothingSent();
    }

    public function test_sender_rejects_malformed_codes_before_contact_delivery(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('verification code has an invalid format');

        (new LaravelContactVerificationSender)->send(
            $this->contact(UserContactType::Email, 'customer@example.test'),
            'code-with-invalid-format',
            AuthChallengePurpose::VerifyContact,
        );
    }

    public function test_yemeni_phone_challenge_uses_the_provider_neutral_sms_gateway(): void
    {
        $gateway = Mockery::mock(SmsGateway::class);
        $gateway->shouldReceive('send')
            ->once()
            ->with('+967771234567', Mockery::on(fn (string $message): bool => str_contains($message, '042781')));

        $sender = new LaravelContactVerificationSender($gateway);
        $this->assertTrue($sender->supports(UserContactType::Phone));
        $sender->send(
            $this->contact(UserContactType::Phone, '+967771234567'),
            '042781',
            AuthChallengePurpose::VerifyContact,
        );
    }

    public function test_phone_challenge_fails_closed_until_a_yemen_sms_gateway_is_configured(): void
    {
        $sender = new LaravelContactVerificationSender;
        $this->assertFalse($sender->supports(UserContactType::Phone));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Yemen-capable Identity SMS gateway has not been configured');

        $sender->send(
            $this->contact(UserContactType::Phone, '+967771234567'),
            '042781',
            AuthChallengePurpose::VerifyContact,
        );
    }

    public function test_phone_challenge_rejects_numbers_outside_the_yemeni_mobile_plan(): void
    {
        $gateway = Mockery::mock(SmsGateway::class);
        $gateway->shouldNotReceive('send');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('stored Yemeni mobile contact is invalid');

        (new LaravelContactVerificationSender($gateway))->send(
            $this->contact(UserContactType::Phone, '+12025550123'),
            '042781',
            AuthChallengePurpose::VerifyContact,
        );
    }

    private function contact(UserContactType $type, string $value): UserContact
    {
        $contact = new UserContact;
        $contact->forceFill([
            'id' => 1,
            'type' => $type,
            'value' => $value,
        ]);

        return $contact;
    }
}
