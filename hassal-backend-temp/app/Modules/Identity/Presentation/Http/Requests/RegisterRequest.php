<?php

namespace App\Modules\Identity\Presentation\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

#[FailOnUnknownFields]
final class RegisterRequest extends FormRequest
{
    /**
     * Allow unauthenticated clients to request account registration.
     * السماح للزوار غير المصادق عليهم بطلب إنشاء حساب.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Define the registration input contract and reject system-owned fields.
     * تحديد مدخلات التسجيل ورفض الحقول التي يديرها النظام.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required_without:phone',
                'prohibits:phone',
                'string',
                'email',
                'max:254',
            ],
            // ContactNormalizer owns Yemeni phone syntax and canonicalization; this rule only bounds input size.
            // يتولى ContactNormalizer صيغة الهاتف اليمني وتوحيدها؛ وتحد هذه القاعدة حجم المدخل فقط.
            'phone' => [
                'required_without:email',
                'prohibits:email',
                'string',
                'max:512',
            ],
            'password' => [
                'required',
                'string',
                Password::min(12),
                'max:72',
                'confirmed',
            ],
            'password_confirmation' => ['required', 'string', 'max:72'],

            // These values are generated or changed only by trusted Identity workflows.
            // هذه القيم ينشئها النظام أو يغيرها عبر تدفقات Identity الموثوقة فقط.
            'status' => ['missing'],
            'verified_at' => ['missing'],
            'last_login_at' => ['missing'],
            'password_hash' => ['missing'],
            'public_id' => ['missing'],
        ];
    }
}
