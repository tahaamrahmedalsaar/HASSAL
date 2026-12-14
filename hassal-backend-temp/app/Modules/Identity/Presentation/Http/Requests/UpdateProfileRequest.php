<?php

namespace App\Modules\Identity\Presentation\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Accept only the public profile name field for the current authenticated account.
 * يقبل حقل اسم الملف الشخصي العام للحساب المصادق عليه فقط.
 */
#[FailOnUnknownFields]
final class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name') && is_string($this->input('name'))) {
            $this->merge(['name' => trim((string) $this->input('name'))]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'min:1', 'max:150'],

            // Server-owned and credential fields must not be set through profile update.
            // حقول النظام وبيانات الاعتماد لا يجوز تعيينها عبر تحديث الملف الشخصي.
            'status' => ['missing'],
            'verified_at' => ['missing'],
            'last_login_at' => ['missing'],
            'password_hash' => ['missing'],
            'password' => ['missing'],
            'password_confirmation' => ['missing'],
            'public_id' => ['missing'],
            'remember_token' => ['missing'],
        ];
    }
}
