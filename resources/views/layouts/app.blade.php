<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
        <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=IBM+Plex+Serif:wght@400;500;600;700&display=swap" rel="stylesheet">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Billing') · Abdallah Elhasany</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="site-header">
    <div class="inner">
        <a class="wordmark" href="{{ url('/') }}">Abdallah Elhasany<small>Invoice &amp; Subscription</small></a>
        @auth
            <nav class="nav">
                <a href="{{ route('billing') }}" class="{{ request()->routeIs('billing', 'invoices.*', 'subscriptions.*') ? 'active' : '' }}">Billing</a>
                <a href="{{ route('plans') }}" class="{{ request()->routeIs('plans') ? 'active' : '' }}">Plans</a>
                @can('view-admin')
                    <a href="{{ route('admin.subscriptions.index') }}" class="{{ request()->routeIs('admin.*') ? 'active' : '' }}">All subscriptions</a>
                @endcan
            </nav>
            <div class="who">
                <span>{{ auth()->user()->name }}</span>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-quiet" type="submit">Sign out</button></form>
            </div>
        @endauth
    </div>
</header>
<main class="page">
    @if (session('status'))
        <div class="alert alert-ok" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any() && ! request()->routeIs('login'))
        <div class="alert alert-danger" role="alert">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif
    @yield('content')
</main>
<footer class="site-footer">Abdallah Elhasany | عبدالله الحسني</footer>
</body>
</html>
