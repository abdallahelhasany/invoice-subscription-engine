@extends('layouts.app')
@section('title', 'Plans')
@section('content')
<h1 class="page-title">Plans</h1>
<p class="page-sub">Monthly or yearly billing. Yearly plans cost ten months.</p>

@if ($current)
    <div class="alert alert-warn">You already have a {{ $current->plan->name }} subscription. Change plan from your <a href="{{ route('billing') }}">billing page</a>.</div>
@endif

@foreach (['month' => 'Monthly', 'year' => 'Yearly'] as $interval => $label)
    <h2 style="font-size:16px;font-weight:600;color:var(--brand-ink);margin:24px 0 12px">{{ $label }}</h2>
    <div class="grid-3">
        @foreach ($plans[$interval] ?? [] as $plan)
            <div class="card">
                <div style="font-weight:600;color:var(--brand-ink)">{{ $plan->name }}</div>
                <div class="plan-price">@money($plan->price_cents)<small> / {{ $interval }}</small></div>
                <p class="meta" style="margin:8px 0 20px">
                    @if ($plan->trial_days > 0 && $trialAvailable) {{ $plan->trial_days }}-day free trial, no invoice until it ends
                    @else Billed today @endif
                </p>
                @unless ($current)
                    <form method="post" action="{{ route('subscriptions.store') }}">
                        @csrf
                        <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                        <label for="token-{{ $plan->id }}">Payment method</label>
                        <select id="token-{{ $plan->id }}" name="payment_token">
                            @foreach (config('billing.simulated_cards') as $token => $text)
                                <option value="{{ $token }}">{{ $text }}</option>
                            @endforeach
                        </select>
                        <button class="btn" type="submit" style="width:100%;margin-top:12px">{{ $plan->trial_days > 0 && $trialAvailable ? 'Start free trial' : 'Subscribe' }}</button>
                    </form>
                @endunless
            </div>
        @endforeach
    </div>
@endforeach
@endsection
