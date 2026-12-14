<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\RegisterUserData;
use App\Modules\Identity\Application\Services\AuthChallengeService;
use App\Modules\Identity\Application\Services\ContactNormalizer;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserContactType;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Events\UserRegistered;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Shared\Application\Idempotency\ExecuteIdempotentRequest;
use App\Modules\Shared\Domain\Idempotency\IdempotencyResult;
use App\Modules\Shared\Domain\Idempotency\IdempotencyScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Creates a pending Identity account and its primary contact exactly once per request key.
 * ينشئ حساب Identity معلقاً وقناة اتصاله الأساسية مرة واحدة لكل مفتاح طلب.
 */
final class RegisterUser
{
    public function __construct(
        private readonly ContactNormalizer $contactNormalizer,
        private readonly ExecuteIdempotentRequest $idempotency,
        private readonly AuthChallengeService $authChallenges,
    ) {}

    public function execute(RegisterUserData $data, string $idempotencyKey): IdempotencyResult
    {
        try {
            $contact = $this->contactNormalizer->normalize($data->email ?? $data->phone ?? '');
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                ($data->email !== null ? 'email' : 'phone') => 'The selected contact value is invalid.',
            ]);
        }

        $expectedType = $data->email !== null ? UserContactType::Email : UserContactType::Phone;

        if ($contact->type !== $expectedType) {
            throw ValidationException::withMessages([
                ($data->email !== null ? 'email' : 'phone') => 'The selected contact value is invalid.',
            ]);
        }

        // Hash the normalized contact and raw password with the server key; never persist or log the password.
        // نحسب بصمة الاتصال الموحد وكلمة المرور بمفتاح الخادم دون حفظ كلمة المرور أو تسجيلها.
        $canonicalPayload = [
            'name' => $data->name,
            'contact_type' => $contact->type->value,
            'contact_value' => $contact->value,
            'password' => $data->password,
        ];

        return $this->idempotency->execute(
            IdempotencyScope::System,
            0,
            'identity.register',
            $idempotencyKey,
            $canonicalPayload,
            function () use ($data, $contact): array {
                return DB::transaction(function () use ($data, $contact): array {
                    // Do not create a pending account if the selected channel has no configured safe delivery path.
                    // لا ننشئ حساباً معلقاً إذا لم يكن لقناة الاتصال المحددة مسار إرسال آمن ومهيأ.
                    if (! $this->authChallenges->supports($contact->type)) {
                        return $this->acceptedResponse();
                    }

                    if ($this->contactAlreadyRegistered($contact->type, $contact->value)) {
                        // A generic accepted response prevents the endpoint from confirming account existence.
                        // تمنع الاستجابة العامة تأكيد وجود حساب مرتبط بوسيلة الاتصال.
                        return $this->acceptedResponse();
                    }

                    $user = new User;
                    $user->forceFill([
                        'public_id' => (string) Str::ulid(),
                        'name' => $data->name,
                        'email' => $contact->type === UserContactType::Email ? $contact->value : null,
                        'phone_e164' => $contact->type === UserContactType::Phone ? $contact->value : null,
                        // The User model's hashed cast delegates secure password storage to Laravel.
                        // يفوض Cast التجزئة في نموذج User تخزين كلمة المرور بأمان إلى Laravel.
                        'password_hash' => $data->password,
                        'status' => UserStatus::PendingVerification,
                    ]);
                    $user->save();

                    $contactRecord = $user->contacts()->create([
                        'type' => $contact->type,
                        'value' => $contact->value,
                        'is_primary' => true,
                        'verified_at' => null,
                    ]);

                    // Persist the challenge with the account and defer delivery until the outer transaction commits.
                    // نحفظ التحدي مع الحساب ونؤجل الإرسال إلى ما بعد اعتماد المعاملة الخارجية.
                    $this->authChallenges->issue($user, $contactRecord, AuthChallengePurpose::VerifyContact);

                    // Dispatch only after the outer transaction commits; no secrets are included.
                    // يُطلق الحدث فقط بعد اعتماد المعاملة الخارجية ولا يتضمن أسراراً.
                    DB::afterCommit(function () use ($user): void {
                        Event::dispatch(new UserRegistered($user->public_id));
                    });

                    return $this->acceptedResponse();
                });
            },
        );
    }

    private function contactAlreadyRegistered(UserContactType $type, string $value): bool
    {
        $users = User::query();

        if ($type === UserContactType::Email) {
            $users->where('email', $value);
        } else {
            $users->where('phone_e164', $value);
        }

        return $users->exists()
            || DB::table('user_contacts')->where('type', $type->value)->where('value', $value)->exists();
    }

    /** @return array{response_code: int, response_json: array{message: string}} */
    private function acceptedResponse(): array
    {
        return [
            'response_code' => 202,
            'response_json' => [
                'message' => 'If registration can proceed, verification instructions will be sent to the contact.',
            ],
        ];
    }
}
