<?php

namespace App\Http\Requests\Manage;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PromoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role?->value, ['admin', 'staff'], true);
    }

    public function rules(): array
    {
        $promoId = $this->route('promo')?->id;

        return [
            'code' => [
                'required', 'string', 'max:50', 'alpha_dash',
                Rule::unique('promos', 'code')->ignore($promoId),
            ],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'value' => [
                'required', 'numeric', 'min:0',
                function ($attribute, $value, $fail) {
                    if ($this->input('type') === 'percentage' && $value > 100) {
                        $fail('Percentage discount cannot exceed 100.');
                    }
                },
            ],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'applies_to' => ['required', Rule::in(['service', 'product', 'all'])],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['boolean'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'service_ids' => ['array'],
            'service_ids.*' => ['uuid', 'exists:services,id'],
            'product_ids' => ['array'],
            'product_ids.*' => ['uuid', 'exists:products,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique' => 'This promo code is already in use.',
            'ends_at.after_or_equal' => 'End date must be the same as or after the start date.',
        ];
    }
}
