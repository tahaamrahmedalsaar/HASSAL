<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\VerifyUserContactData;
use App\Modules\Identity\Application\Services\AuthChallengeService;
use App\Modules\Identity\Application\Services\ContactNormalizer;
use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Events\UserContactVerified;
use App\Modules\Identity\Domain\Exceptions\InvalidAuthChallenge;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Domain\Models\UserContact;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;

/** Verifies a contact and activates an eligible pending account atomically.
 * يتحقق من جهة الاتصال ويفعل الحساب المعلق المؤهل ضمن معاملة واحدة.
 */
final class VerifyUserContact
{
    public function __construct(
        private readonly ContactNormalizer $normalizer,
        private readonly AuthChallengeService $challenges,
    ) {}

    public function execute(VerifyUserContactData $data): bool
    {
        try {
            $normalized = $this->normalizer->normalize($data->contact);
        } catch (InvalidArgumentException) {
            return false;
        }

        // Resolve an initial owner id, then lock records in the same order used by challenge issuance.
        // نحدد المالك مبدئياً ثم نقفل السجلات بالترتيب نفسه المستخدم عند إصدار التحدي.
        $candidate = UserContact::query()
            ->where('type', $normalized->type->value)
            ->where('value', $normalized->value)
            ->first();

        if ($candidate === null) {
            return false;
        }

        return DB::transaction(function () use ($candidate, $normalized, $data): bool {
            $user = User::query()->whereKey($candidate->user_id)->lockForUpdate()->first();
            if ($user === null) {
                return false;
            }

            $contact = UserContact::query()
                ->whereKey($candidate->getKey())
                ->where('user_id', $user->getKey())
                ->where('type', $normalized->type->value)
                ->where('value', $normalized->value)
                ->lockForUpdate()
                ->first();

            if ($contact === null) {
                return false;
            }

            // Reject replay after another request has already verified this contact.
            // نرفض إعادة الاستخدام بعد أن يكون طلب آخر قد تحقق من جهة الاتصال.
            if ($contact->verified_at !== null) {
                return false;
            }

            try {
                if (! $this->challenges->consume($user, $contact, AuthChallengePurpose::VerifyContact, $data->code)) {
                    return false;
                }
            } catch (InvalidAuthChallenge) {
                return false;
            }

            $verifiedAt = now();
            $contact->forceFill(['verified_at' => $verifiedAt])->save();

            // Only primary verification activates pending accounts; suspended and closed states are preserved.
            // لا يفعل الحساب المعلق إلا تحقق قناته الأساسية؛ وتحافظ حالتا الإيقاف والإغلاق على وضعهما.
            if ($contact->is_primary && $user->status === UserStatus::PendingVerification) {
                $user->forceFill([
                    'status' => UserStatus::Active,
                    'verified_at' => $verifiedAt,
                ])->save();
            }

            // Dispatch after commit so a rollback cannot publish a false verification event.
            // يُطلق الحدث بعد الاعتماد كي لا ينشر تراجع المعاملة حدث تحقق كاذباً.
            DB::afterCommit(function () use ($user, $contact): void {
                Event::dispatch(new UserContactVerified(
                    $user->public_id,
                    $contact->type,
                ));
            });

            return true;
        }, 3);
    }
}
