<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
        <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=IBM+Plex+Serif:wght@400;500;600;700&display=swap" rel="stylesheet">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') · Abdallah Elhasany</title>
    <link rel="stylesheet" href="/css/app.css">
</head>
<body>
<header class="site-header"><div class="inner"><a class="wordmark" href="/">Abdallah Elhasany<small>Invoice &amp; Subscription</small></a></div></header>
<main class="page">
    <div class="card errorbox">
        <div class="code">@yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a class="btn" href="/">Back to billing</a>
    </div>
</main>
<footer class="site-footer">Abdallah Elhasany | عبدالله الحسني</footer>
</body>
</html>
