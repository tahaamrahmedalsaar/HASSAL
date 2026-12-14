<?php

namespace App\Modules\Identity\Infrastructure\Notifications;

use App\Modules\Identity\Domain\Contracts\ContactVerificationSender;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Models\UserContact;

/**
 * Keeps test/development deliveries in process memory only; it never logs or persists codes.
 * يحتفظ بإرسالات التطوير والاختبار في الذاكرة فقط؛ ولا يسجل الرموز أو يخزنها.
 */
class FakeContactVerificationSender implements ContactVerificationSender
{
    /** @var list<array{contact_id: int, purpose: string, code: string}> */
    public array $deliveries = [];

    public function supports(UserContactType $type): bool
    {
        return true;
    }

    public function send(UserContact $contact, string $plainTextCode, AuthChallengePurpose $purpose): void
    {
        $this->deliveries[] = [
            'contact_id' => (int) $contact->getKey(),
            'purpose' => $purpose->value,
            'code' => $plainTextCode,
        ];
    }
}
