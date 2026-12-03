<?php

namespace App\Http\Requests;

use App\Actions\Billing\CancelSubscription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', $this->route('subscription')) ?? false;
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::in([CancelSubscription::AT_PERIOD_END, CancelSubscription::NOW])],
        ];
    }
}
