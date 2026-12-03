<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', $this->route('subscription')) ?? false;
    }

    public function rules(): array
    {
        return [
            'payment_token' => ['required', Rule::in(array_keys(config('billing.simulated_cards')))],
        ];
    }
}
