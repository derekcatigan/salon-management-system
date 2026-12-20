<?php

namespace App\Http\Requests\Website;

use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Booking $booking */
        $booking = $this->route('booking');

        return $this->user() !== null && $booking && $booking->customer_id === $this->user()->id;
    }

    public function rules(): array
    {
        return [
            'reason' => [
                'required',
                'string',
                'min:3',
                'max:100',
                Rule::in([
                    'Changed my mind',
                    'Schedule conflict',
                    'Feeling unwell',
                    'Found another salon',
                    'Financial reasons',
                    'Other',
                ]),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Please tell us why you are cancelling.',
            'reason.in' => 'Please pick a reason from the list.',
            'notes.max' => 'Notes can be at most 500 characters.',
        ];
    }
}
