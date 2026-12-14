<?php

namespace App\Modules\Identity\Presentation\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

/** Validates a contact without checking whether an account exists.
 * يتحقق من جهة الاتصال دون فحص وجود الحساب.
 */
#[FailOnUnknownFields]
final class ResendChallengeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['contact' => ['required', 'string', 'max:512']];
    }
}
