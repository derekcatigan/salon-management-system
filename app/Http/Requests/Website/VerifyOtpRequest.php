<?php

namespace App\Http\Requests\Website;

use Illuminate\Foundation\Http\FormRequest;

class VerifyOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('email')) {
            $merge['email'] = trim((string) $this->input('email'));
        }

        if ($this->has('otp')) {
            $merge['otp'] = preg_replace('/\D/', '', (string) $this->input('otp'));
        }

        if ($merge) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'otp' => ['required', 'string', 'digits:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Email is required.',
            'email.email' => 'Please enter a valid email address.',
            'otp.required' => 'Enter the 6-digit code.',
            'otp.digits' => 'The code must be exactly 6 digits.',
        ];
    }
}
