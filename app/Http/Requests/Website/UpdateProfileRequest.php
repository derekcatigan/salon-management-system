<?php

namespace App\Http\Requests\Website;

use App\Models\Profile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Normalize inputs before validation so case/whitespace variants
     * cannot bypass the duplicate checks.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['firstname', 'middlename', 'lastname', 'suffix', 'contact'] as $field) {
            if ($this->has($field)) {
                $merge[$field] = $this->normalizeNullableString($this->input($field));
            }
        }

        if ($merge) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $user = $this->user();
        $profileId = $user?->profile?->id;

        $rules = [
            'firstname' => ['nullable', 'string', 'max:100'],
            'middlename' => ['nullable', 'string', 'max:100'],
            'lastname' => ['nullable', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'birthdate' => ['nullable', 'date', 'before:today'],
            'address' => ['nullable', 'string', 'max:500'],
        ];

        // Contact is unique across all profiles (self-excluded).
        $rules['contact'] = [
            'nullable',
            'string',
            'min:7',
            'max:30',
            Rule::unique('profiles', 'contact')->ignore($profileId),
        ];

        // Only validate password fields when a new password was provided
        if ($this->filled('password')) {
            $rules['current_password'] = ['required', 'current_password'];
            $rules['password'] = [
                'required',
                'string',
                'confirmed',
                Password::min(8)->letters()->mixedCase()->numbers(),
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'contact.unique' => 'This contact number is already registered to another account.',
            'current_password.required' => 'Enter your current password to make a change.',
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.confirmed' => 'Passwords do not match.',
            'password.min' => 'Password must be at least 8 characters.',
            'birthdate.before' => 'Birthdate must be in the past.',
        ];
    }

    /**
     * Composite uniqueness for firstname + lastname + suffix.
     * Case-insensitive; treats NULL suffix as ''; self-excluded.
     * Fires only when both firstname and lastname are non-empty.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $firstname = $this->normalizeName($this->input('firstname'));
                $lastname = $this->normalizeName($this->input('lastname'));
                $suffix = $this->normalizeName($this->input('suffix'));

                if ($firstname === '' || $lastname === '') {
                    return;
                }

                $profileId = $this->user()?->profile?->id;

                $duplicate = Profile::query()
                    ->when($profileId, fn ($q) => $q->whereKeyNot($profileId))
                    ->whereRaw('LOWER(TRIM(firstname)) = ?', [$firstname])
                    ->whereRaw('LOWER(TRIM(lastname)) = ?', [$lastname])
                    ->whereRaw("LOWER(TRIM(COALESCE(suffix, ''))) = ?", [$suffix])
                    ->exists();

                if ($duplicate) {
                    $validator->errors()->add(
                        'firstname',
                        'A user with this name already exists. Please check the first name, last name, and suffix.'
                    );
                }
            },
        ];
    }

    private function normalizeName($value): string
    {
        return Str::lower(Str::squish((string) ($value ?? '')));
    }

    private function normalizeNullableString($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
