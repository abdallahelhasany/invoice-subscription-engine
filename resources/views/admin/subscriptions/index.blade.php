@extends('layouts.app')
@section('title', 'All subscriptions')
@section('content')
<h1 class="page-title">All subscriptions</h1>
<p class="page-sub">Recurring revenue and the state of every customer.</p>

<div class="grid-4">
    <div class="card stat"><div class="label">MRR</div><div class="value">@money($mrr['mrr_cents'])</div><div class="note">{{ $mrr['paying'] }} paying subscriptions</div></div>
    <div class="card stat"><div class="label">ARR</div><div class="value">@money($mrr['arr_cents'])</div><div class="note">MRR x 12</div></div>
    <div class="card stat"><div class="label">At risk (past due)</div><div class="value" style="color:var(--warn)">@money($mrr['at_risk_cents'])</div><div class="note">included in MRR</div></div>
    <div class="card stat"><div class="label">Trialing</div><div class="value">{{ $counts['trialing'] ?? 0 }}</div><div class="note">not counted in MRR</div></div>
</div>

<div class="card" style="margin-top:16px">
    <h2>MRR by plan</h2>
    @php($max = max(1, collect($mrr['by_plan'])->max('mrr_cents') ?? 1))
    @forelse ($mrr['by_plan'] as $row)
        <div style="display:grid;grid-template-columns:200px 1fr 140px;gap:16px;align-items:center;margin-bottom:12px">
            <span>{{ $row["plan"] }} <span class="meta">{{ $row["interval"] }}ly &times; {{ $row["subscribers"] }}</span></span>
            <div class="bar"><span style="width:{{ round($row['mrr_cents'] / $max * 100) }}%"></span></div>
            <span class="num" style="text-align:right;font-variant-numeric:tabular-nums">@money($row['mrr_cents'])</span>
        </div>
    @empty
        <div class="meta">No paying subscriptions yet.</div>
    @endforelse
</div>

<div style="margin-top:24px" class="chips">
    <a class="chip {{ $filter ? '' : 'active' }}" href="{{ route('admin.subscriptions.index') }}">All</a>
    @foreach (\App\Enums\SubscriptionStatus::cases() as $status)
        <a class="chip {{ $filter === $status ? 'active' : '' }}" href="{{ route('admin.subscriptions.index', ['status' => $status->value]) }}">{{ $status->label() }} ({{ $counts[$status->value] ?? 0 }})</a>
    @endforeach
</div>

<div class="card table-card">
    <table class="data">
        <thead><tr><th>Customer</th><th>Plan</th><th>Status</th><th>Period ends</th><th>Cancels</th><th class="num">Credit</th></tr></thead>
        <tbody>
        @forelse ($subscriptions as $subscription)
            <tr>
                <td><a href="{{ route('subscriptions.show', $subscription) }}">{{ $subscription->user->name }}</a><div class="meta">{{ $subscription->user->email }}</div></td>
                <td>{{ $subscription->plan->name }}<div class="meta">@money($subscription->plan->price_cents) / {{ $subscription->plan->interval->value }}</div></td>
                <td><x-status-badge :tone="$subscription->status->tone()">{{ $subscription->status->label() }}</x-status-badge></td>
                <td>{{ $subscription->isTerminal() ? 'Ended '.$subscription->ended_at?->format('M j, Y') : $subscription->current_period_end->format('M j, Y') }}</td>
                <td>{{ $subscription->cancel_at_period_end ? 'At period end' : '-' }}</td>
                <td class="num">@money($subscription->credit_cents)</td>
            </tr>
        @empty
            <tr><td colspan="6" class="meta">No subscriptions match this filter.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div class="pagination-wrap">{{ $subscriptions->links() }}</div>
</div>
@endsection
