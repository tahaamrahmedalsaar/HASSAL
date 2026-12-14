<?php

namespace App\Modules\Identity\Presentation\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

#[FailOnUnknownFields]
final class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'identifier' => ['bail', 'required', 'string', 'max:512'],
            'code' => ['bail', 'required', 'string', 'regex:/\A[0-9]{6}\z/D'],
            'password' => ['bail', 'required', 'string', Password::min(12), 'max:72', 'confirmed'],
            'password_confirmation' => ['bail', 'required', 'string', 'max:72'],
        ];
    }
}
