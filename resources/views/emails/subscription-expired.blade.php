<p>Hi {{ $subscription->user->name }},</p>
<p>We tried to collect your {{ $subscription->plan->name }} payment several times without success, so the subscription has expired and the unpaid invoice was closed. You can start a new subscription any time: {{ url('/plans') }}</p>
<p>Abdallah Elhasany | عبدالله الحسني</p>
