<?php

namespace App\Http\Requests\Manage;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && in_array($user->role->value, ['admin', 'staff'], true);
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['cancelled', 'rescheduled', 'note'])],
            'reason' => ['required', 'string', 'min:3', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'action.in' => 'Action must be cancelled, rescheduled, or note.',
            'reason.required' => 'Please provide a reason.',
            'reason.min' => 'Reason must be at least 3 characters.',
        ];
    }
}
