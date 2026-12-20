<?php

namespace App\Http\Requests\Website;

use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RescheduleBookingRequest extends FormRequest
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
            'booking_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time_slot' => ['required', 'string', 'max:20'],
            'reason' => [
                'required',
                'string',
                'min:3',
                'max:100',
                Rule::in([
                    'Schedule conflict',
                    'Feeling unwell',
                    'Transportation issue',
                    'Work emergency',
                    'Weather',
                    'Other',
                ]),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'booking_date.required' => 'Please choose a new date.',
            'booking_date.after_or_equal' => 'The new date must be today or later.',
            'time_slot.required' => 'Please choose a new time.',
            'reason.required' => 'Please tell us why you are rescheduling.',
            'reason.in' => 'Please pick a reason from the list.',
        ];
    }
}
