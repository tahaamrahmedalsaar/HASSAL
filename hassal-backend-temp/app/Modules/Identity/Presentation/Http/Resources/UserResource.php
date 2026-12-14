<?php

namespace App\Modules\Identity\Presentation\Http\Resources;

use App\Modules\Identity\Domain\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Allowlist for public Identity account fields returned to the authenticated user.
 * قائمة الحقول العامة المسموح بإعادتها للمستخدم المصادق عليه في Identity.
 */
final class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        // Resolve this resource from the owner loaded by Sanctum; never accept an alternate ID here.
        // يحل هذا المورد المستخدم المالك الذي حمّلته Sanctum فقط؛ ولا يقبل معرفاً بديلاً هنا.
        return [
            'public_id' => $user->public_id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_e164' => $user->phone_e164,
            'status' => $user->status->value,
            'verified_at' => $user->verified_at?->toJSON(),
            'last_login_at' => $user->last_login_at?->toJSON(),
        ];
    }
}
