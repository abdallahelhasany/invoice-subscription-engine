<p>Hi {{ $subscription->user->name }},</p>
@if ($subscription->status->value === 'trialing')
<p>Your free trial of {{ $subscription->plan->name }} ends on {{ $subscription->current_period_end->format('F j, Y') }}. After that we will charge @money($subscription->plan->price_cents) to your {{ $subscription->paymentLabel() }}.</p>
@else
<p>Your {{ $subscription->plan->name }} subscription renews on {{ $subscription->current_period_end->format('F j, Y') }}. We will charge @money($subscription->plan->price_cents) to your {{ $subscription->paymentLabel() }}.</p>
@endif
<p>You can change plan or cancel before then from your billing page: {{ url('/billing') }}</p>
<p>Abdallah Elhasany | عبدالله الحسني</p>
