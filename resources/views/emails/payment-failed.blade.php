<p>Hi {{ $subscription->user->name }},</p>
<p>We could not collect @money($invoice->total_cents) for invoice {{ $invoice->number }} ({{ $subscription->paymentLabel() }}).</p>
@if ($nextRetryAt)
<p>We will try again on {{ $nextRetryAt->format('F j, Y') }}. To avoid losing access, update your payment method before then: {{ url('/billing') }}</p>
@endif
<p>Abdallah Elhasany | عبدالله الحسني</p>
