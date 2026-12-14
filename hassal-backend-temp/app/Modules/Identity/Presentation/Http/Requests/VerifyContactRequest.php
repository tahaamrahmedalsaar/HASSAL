<?php

namespace App\Modules\Identity\Presentation\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

/** Validates the public contact and six-digit proof accepted by verification.
 * يتحقق من جهة الاتصال العامة ورمز الإثبات ذي الخانات الست المقبول للتحقق.
 */
#[FailOnUnknownFields]
final class VerifyContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'contact' => ['required', 'string', 'max:512'],
            'code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/D'],
        ];
    }
}
