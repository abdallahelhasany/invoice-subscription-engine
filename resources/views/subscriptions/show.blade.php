@extends('layouts.app')
@section('title', 'Subscription #'.$subscription->id)
@section('content')
<div class="row-between">
    <div>
        <h1 class="page-title">Subscription #{{ $subscription->id }}</h1>
        <p class="page-sub">{{ $subscription->user->name }} ({{ $subscription->user->email }})</p>
    </div>
    <x-status-badge :tone="$subscription->status->tone()">{{ $subscription->status->label() }}</x-status-badge>
</div>

<div class="card">
    <dl class="facts">
        <dt>Plan</dt><dd>{{ $subscription->plan->name }}, @money($subscription->plan->price_cents) per {{ $subscription->plan->interval->value }}</dd>
        <dt>Current period</dt><dd>{{ $subscription->current_period_start->format('M j, Y') }} to {{ $subscription->current_period_end->format('M j, Y') }}</dd>
        @if ($subscription->trial_ends_at)<dt>Trial</dt><dd>ends {{ $subscription->trial_ends_at->format('M j, Y') }}</dd>@endif
        <dt>Cancellation</dt><dd>{{ $subscription->cancel_at_period_end ? 'Scheduled for the end of the period' : ($subscription->isTerminal() ? 'Ended '.$subscription->ended_at?->format('M j, Y') : 'None') }}</dd>
        @if ($subscription->status->value === 'past_due')
            <dt>Dunning</dt><dd>Retry {{ $subscription->dunning_attempts }} of {{ count(config('billing.dunning_retry_days')) }} done, next on {{ $subscription->next_retry_at?->format('M j, Y') }}</dd>
        @endif
        <dt>Payment method</dt><dd>{{ $subscription->paymentLabel() }}</dd>
        <dt>Account credit</dt><dd>@money($subscription->credit_cents)</dd>
    </dl>
</div>

<div class="card table-card" style="margin-top:16px">
    <div class="card-head"><h2>Invoices</h2></div>
    <table class="data">
        <thead><tr><th>Invoice</th><th>Issued</th><th>Type</th><th class="num">Amount</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($invoices as $invoice)
            <tr>
                <td><a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->number }}</a></td>
                <td>{{ $invoice->issued_at->format('M j, Y') }}</td>
                <td>{{ $invoice->type->label() }}</td>
                <td class="num">@money($invoice->total_cents)</td>
                <td><x-status-badge :tone="$invoice->status->tone()">{{ $invoice->status->label() }}</x-status-badge></td>
            </tr>
        @empty
            <tr><td colspan="5" class="meta">No invoices yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="card" style="margin-top:16px">
    <h2>History</h2>
    <ul class="timeline">
        @foreach ($events as $event)
            <li>
                <span class="meta">{{ $event->occurred_at->format('M j, Y H:i') }}</span>
                <span>
                    @if ($event->type === 'status_changed')
                        {{ $event->from_status->label() }} to {{ $event->to_status->label() }}
                    @else
                        {{ ucfirst(str_replace('_', ' ', $event->type)) }}
                    @endif
                    @if ($event->note)<span class="meta"> &middot; {{ $event->note }}</span>@endif
                </span>
            </li>
        @endforeach
    </ul>
</div>
<p style="margin-top:16px">
    @can('manage', $subscription)<a href="{{ route('billing') }}">Back to billing</a>@else<a href="{{ route('admin.subscriptions.index') }}">Back to all subscriptions</a>@endcan
</p>
@endsection
