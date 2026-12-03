<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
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
