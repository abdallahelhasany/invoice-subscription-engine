@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
<div style="max-width:420px;margin:40px auto 0">
    <h1 class="page-title">Sign in</h1>
    <p class="page-sub">Manage your plan, invoices and payment method.</p>
    <form class="card" method="post" action="{{ url('/login') }}">
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            @error('email')<div class="error-text">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" required autocomplete="current-password">
        </div>
        <div style="margin-top:24px"><button class="btn" type="submit" style="width:100%">Sign in</button></div>
    </form>
    @if (app()->environment('local'))
        <p class="meta" style="margin-top:16px;text-align:center">Demo accounts: admin@billing.test or alice@billing.test, password &ldquo;password&rdquo;.</p>
    @endif
</div>
@endsection
