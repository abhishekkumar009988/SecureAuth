<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class IdentityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        $email = ['required', 'string', 'max:254', 'email:rfc'];
        $password = ['bail', 'required', 'string', 'max:72', Password::min(12)->mixedCase()->numbers()->symbols()];

        if (! $this->is('api/register') || $this->has('password_confirmation')) {
            $password[] = 'confirmed';
        }

        return match ($this->route()->getActionMethod()) {
            'register' => ['name' => ['required', 'string', 'max:100'], 'email' => $email, 'password' => $password],
            'login' => ['email' => $email, 'password' => ['required', 'string', 'max:256'], 'remember' => ['sometimes', 'boolean']],
            'verifyOtp' => ['email' => $email, 'code' => ['required', 'string', 'regex:/^\d{6}$/D']],
            'verifyLink' => ['token' => ['required', 'string', 'size:64']],
            'forgot','resend' => ['email' => $email],
            'reset' => ['token' => ['required', 'string', 'size:64'], 'password' => $password],
            'changePassword' => ['current_password' => ['required', 'string'], 'password' => $password],
            'changeEmail' => ['email' => $email, 'current_password' => ['required', 'string']],
            default => [],
        };
    }
}
