@extends('layouts.app')
@section('title', 'Billing')
@section('content')
<h1 class="page-title">Billing</h1>
<p class="page-sub">Your subscription, invoices and payment method.</p>

@if ($subscription)
    @php($ended = $subscription->isTerminal())
    @php($manageable = ! $ended)
    <div class="card">
        <div class="row-between" style="margin-bottom:16px">
            <h2 style="margin:0">{{ $subscription->plan->name }}</h2>
            <x-status-badge :tone="$subscription->status->tone()">{{ $subscription->status->label() }}</x-status-badge>
        </div>

        @if ($subscription->status->value === 'past_due')
            <div class="alert alert-warn">
                Your last payment failed.
                @if ($subscription->next_retry_at) We will try again on {{ $subscription->next_retry_at->format('M j, Y') }}. @endif
                Update your payment method and retry now to keep your subscription.
            </div>
        @endif
        @if ($subscription->cancel_at_period_end && ! $ended)
            <div class="alert alert-warn">Cancellation is scheduled. Your subscription ends on {{ $subscription->current_period_end->format('M j, Y') }} and you keep access until then.</div>
        @endif
        @if ($subscription->status->value === 'expired')
            <div class="alert alert-danger">This subscription expired after repeated payment failures. Pick a plan to start again.</div>
        @endif

        <dl class="facts">
            <dt>Price</dt><dd>@money($subscription->plan->price_cents) per {{ $subscription->plan->interval->value }}</dd>
            @if ($subscription->status->value === 'trialing')
                <dt>Trial ends</dt><dd>{{ $subscription->trial_ends_at->format('M j, Y') }} (first charge: @money($subscription->plan->price_cents))</dd>
            @elseif (! $ended)
                <dt>Current period</dt><dd>{{ $subscription->current_period_start->format('M j, Y') }} to {{ $subscription->current_period_end->format('M j, Y') }}</dd>
                <dt>{{ $subscription->cancel_at_period_end ? 'Ends on' : 'Renews on' }}</dt><dd>{{ $subscription->current_period_end->format('M j, Y') }}</dd>
            @else
                <dt>Ended</dt><dd>{{ $subscription->ended_at?->format('M j, Y') }}</dd>
            @endif
            <dt>Payment method</dt><dd>{{ $subscription->paymentLabel() }}</dd>
            @if ($subscription->credit_cents > 0)
                <dt>Account credit</dt><dd>@money($subscription->credit_cents), applied to your next invoice</dd>
            @endif
        </dl>
    </div>

    @if ($manageable)
        <div class="grid-2" style="margin-top:16px">
            <div class="card">
                <h2>Payment method</h2>
                <form method="post" action="{{ route('subscriptions.payment-method', $subscription) }}" class="inline-form">
                    @csrf
                    <div class="grow">
                        <label for="payment_token">Card</label>
                        <select id="payment_token" name="payment_token">
                            @foreach (config('billing.simulated_cards') as $token => $label)
                                <option value="{{ $token }}" @selected($subscription->payment_token === $token)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="btn btn-secondary" type="submit">Save</button>
                </form>
                @if ($subscription->status->value === 'past_due')
                    <form method="post" action="{{ route('subscriptions.retry', $subscription) }}" style="margin-top:16px">@csrf
                        <button class="btn" type="submit">Retry payment now</button>
                    </form>
                @endif
                <p class="meta" style="margin:16px 0 0">Payments are simulated in this demo. No card is ever charged.</p>
            </div>

            @if ($subscription->isChargeable())
                <div class="card">
                    <h2>Change plan</h2>
                    <form method="post" action="{{ route('subscriptions.plan', $subscription) }}" class="inline-form">
                        @csrf
                        <div class="grow">
                            <label for="plan_id">New plan</label>
                            <select id="plan_id" name="plan_id">
                                @foreach ($plans->where('id', '!=', $subscription->plan_id) as $plan)
                                    <option value="{{ $plan->id }}">{{ $plan->name }}, @money($plan->price_cents) / {{ $plan->interval->value }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="btn btn-secondary" type="submit">Change</button>
                    </form>
                    <p class="meta" style="margin:16px 0 0">
                        @if ($subscription->status->value === 'trialing')
                            Switching during the trial is free. The new plan is charged when the trial ends.
                        @else
                            You are credited for the unused time on your current plan and charged for the rest of the period on the new one.
                        @endif
                    </p>
                </div>
            @endif
        </div>

        <div class="card" style="margin-top:16px">
            <h2>Cancel subscription</h2>
            @if ($subscription->cancel_at_period_end)
                <form method="post" action="{{ route('subscriptions.resume', $subscription) }}" class="inline-form">@csrf
                    <p style="margin:0;flex:1">Changed your mind? Keep your subscription and it renews on {{ $subscription->current_period_end->format('M j, Y') }}.</p>
                    <button class="btn btn-secondary" type="submit">Keep my subscription</button>
                </form>
            @endif
            <form method="post" action="{{ route('subscriptions.cancel', $subscription) }}" @if($subscription->cancel_at_period_end) style="margin-top:16px" @endif>
                @csrf
                @unless ($subscription->cancel_at_period_end)
                <label class="radio-row"><input type="radio" name="mode" value="period_end" checked>
                    <span>Cancel at the end of the period<small>Keep access until {{ $subscription->current_period_end->format('M j, Y') }}. The period you have already been invoiced for stays billed, nothing after it.</small></span></label>
                @endunless
                <label class="radio-row"><input type="radio" name="mode" value="now" @checked($subscription->cancel_at_period_end)>
                    <span>Cancel now<small>Access stops today and unpaid invoices are voided. Paid invoices are not refunded.</small></span></label>
                <div style="margin-top:16px"><button class="btn btn-danger" type="submit">Cancel subscription</button></div>
            </form>
        </div>
    @else
        <div style="margin-top:16px"><a class="btn" href="{{ route('plans') }}">Choose a plan</a></div>
    @endif
@else
    <div class="empty">
        <p style="margin:0 0 16px">You do not have a subscription yet.</p>
        <a class="btn" href="{{ route('plans') }}">Choose a plan</a>
    </div>
@endif

<div class="card table-card" style="margin-top:16px">
    <div class="card-head"><h2>Invoices</h2></div>
    @if ($invoices->isEmpty())
        <div style="padding:8px 28px 28px" class="meta">No invoices yet. Your first invoice appears when billing starts.</div>
    @else
        <div class="table-wrap" style="margin:0">
        <table class="data">
            <thead><tr><th>Invoice</th><th>Issued</th><th>Covers</th><th>Type</th><th class="num">Amount</th><th>Status</th></tr></thead>
            <tbody>
            @foreach ($invoices as $invoice)
                <tr>
                    <td><a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->number }}</a></td>
                    <td>{{ $invoice->issued_at->format('M j, Y') }}</td>
                    <td>{{ $invoice->period_start->format('M j') }} to {{ $invoice->period_end->format('M j, Y') }}</td>
                    <td>{{ $invoice->type->label() }}</td>
                    <td class="num">@money($invoice->total_cents)</td>
                    <td><x-status-badge :tone="$invoice->status->tone()">{{ $invoice->status->label() }}</x-status-badge></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div class="pagination-wrap">{{ $invoices->links() }}</div>
    @endif
</div>
@endsection
