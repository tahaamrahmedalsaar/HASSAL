<?php

namespace App\Modules\Identity\Presentation\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate the public login payload before it reaches Identity application logic.
 * يتحقق من مدخلات الدخول العامة قبل وصولها إلى منطق تطبيق Identity.
 */
#[FailOnUnknownFields]
final class LoginRequest extends FormRequest
{
    /**
     * Login is available to unauthenticated clients.
     * تسجيل الدخول متاح للعملاء غير المصادق عليهم.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept only the login identifier and password, bounded for safe processing.
     * يقبل معرف الدخول وكلمة المرور فقط، مع تحديد أطوالهما لمعالجة آمنة.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'identifier' => ['bail', 'required', 'string', 'max:512'],
            'password' => ['bail', 'required', 'string', 'max:72'],
        ];
    }
}
