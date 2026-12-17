<?php

namespace App\Http\Requests\Website;

use App\Models\Profile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterWebRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],

            // Name fields
            'firstname' => [
                'required',
                'string',
                'max:100',
                // Duplicate full name check (firstname + lastname + suffix)
                function ($attribute, $value, $fail) {
                    $firstname = mb_strtolower(trim((string) $value));
                    $lastname = mb_strtolower(trim((string) $this->input('lastname')));
                    $suffix = mb_strtolower(trim((string) $this->input('suffix')));

                    $exists = Profile::query()
                        ->whereRaw('LOWER(firstname) = ?', [$firstname])
                        ->whereRaw('LOWER(lastname) = ?', [$lastname])
                        ->whereRaw("LOWER(COALESCE(suffix, '')) = ?", [$suffix])
                        ->exists();

                    if ($exists) {
                        $fail('A profile with this full name already exists.');
                    }
                },
            ],
            'middlename' => ['nullable', 'string', 'max:100'],
            'lastname' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:20'],

            // Contact — unique in profiles table
            'contact' => [
                'required',
                'string',
                'max:20',
                'regex:/^[0-9+\-\s()]+$/',
                'unique:profiles,contact',
            ],

            // Birthdate & address
            'birthdate' => ['required', 'date', 'before:today'],
            'address' => ['required', 'string', 'max:500'],

            // Password
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(8)->letters()->mixedCase()->numbers(),
            ],
            'terms' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Email is required.',
            'email.email' => 'Please enter a valid email address.',
            'email.unique' => 'This email is already registered.',

            'firstname.required' => 'First name is required.',
            'lastname.required' => 'Last name is required.',

            'contact.required' => 'Contact number is required.',
            'contact.regex' => 'Please enter a valid contact number.',
            'contact.unique' => 'This contact number is already registered.',

            'birthdate.required' => 'Birthdate is required.',
            'birthdate.date' => 'Please enter a valid birthdate.',
            'birthdate.before' => 'Birthdate must be in the past.',

            'address.required' => 'Address is required.',

            'password.required' => 'Password is required.',
            'password.confirmed' => 'Passwords do not match.',
            'password.min' => 'Password must be at least 8 characters.',

            'terms.accepted' => 'You must accept the Terms of Service and Privacy Policy.',
        ];
    }
}
