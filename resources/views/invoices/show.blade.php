@extends('layouts.app')
@section('title', 'Invoice '.$invoice->number)
@section('content')
<div class="row-between">
    <div>
        <h1 class="page-title">Invoice {{ $invoice->number }}</h1>
        <p class="page-sub">{{ $invoice->type->label() }}, issued {{ $invoice->issued_at->format('M j, Y') }}</p>
    </div>
    <x-status-badge :tone="$invoice->status->tone()">{{ $invoice->status->label() }}</x-status-badge>
</div>

<div class="card">
    <dl class="facts" style="margin-bottom:24px">
        <dt>Billed to</dt><dd>{{ $invoice->user->name }} ({{ $invoice->user->email }})</dd>
        <dt>Plan</dt><dd>{{ $invoice->subscription->plan->name }}</dd>
        <dt>Covers</dt><dd>{{ $invoice->period_start->format('M j, Y') }} to {{ $invoice->period_end->format('M j, Y') }}</dd>
        @if ($invoice->paid_at)<dt>Paid</dt><dd>{{ $invoice->paid_at->format('M j, Y H:i') }}</dd>@endif
    </dl>
    <div class="table-wrap" style="margin:0 -28px">
        <table class="data">
            <thead><tr><th>Description</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach ($invoice->lines as $line)
                <tr><td>{{ $line->description }}</td><td class="num">@money($line->amount_cents)</td></tr>
            @endforeach
                <tr><td><strong>Total due</strong></td><td class="num"><strong>@money($invoice->total_cents)</strong></td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="card table-card" style="margin-top:16px">
    <div class="card-head"><h2>Payment attempts</h2></div>
    @if ($invoice->attempts->isEmpty())
        <div style="padding:8px 28px 28px" class="meta">{{ $invoice->total_cents === 0 ? 'Nothing to collect on this invoice.' : 'No payment has been attempted yet.' }}</div>
    @else
        <table class="data">
            <thead><tr><th>#</th><th>When</th><th class="num">Amount</th><th>Result</th></tr></thead>
            <tbody>
            @foreach ($invoice->attempts as $attempt)
                <tr>
                    <td>{{ $attempt->attempt_number }}</td>
                    <td>{{ $attempt->attempted_at->format('M j, Y H:i') }}</td>
                    <td class="num">@money($attempt->amount_cents)</td>
                    <td>@if ($attempt->succeeded())<x-status-badge tone="ok">Succeeded</x-status-badge>@else<x-status-badge tone="danger">Failed</x-status-badge> <span class="meta">{{ $attempt->failure_reason }}</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
<p style="margin-top:16px"><a href="{{ route('billing') }}">Back to billing</a></p>
@endsection
