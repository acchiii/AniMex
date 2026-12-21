<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $siteName = config('app.name', 'AnimeHell');
        $metaTitle = trim($__env->yieldContent('title', $siteName));
        $metaDescription = trim($__env->yieldContent('meta_description', 'Watch anime on AnimeHell. Browse, stream, and track your favorite series.'));
        $metaRobots = trim($__env->yieldContent('meta_robots', 'index,follow'));
        $canonical = trim($__env->yieldContent('canonical', url()->current()));
        $ogImage = trim($__env->yieldContent('og_image', asset('og-image.svg')));
        $ogType = trim($__env->yieldContent('og_type', 'website'));
    @endphp
    <title>{{ $metaTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="robots" content="{{ $metaRobots }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta name="theme-color" content="#0a0a0f">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $metaTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="preconnect" href="https://s4.anilist.co" crossorigin>
    <link rel="preload" href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet"></noscript>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        (function() {
            const stored = localStorage.getItem('theme');
            if (stored) {
                if (stored === 'dark') document.documentElement.classList.add('dark');
                else document.documentElement.classList.remove('dark');
            } else if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
    <style>
        * { scrollbar-width: none; }
        *::-webkit-scrollbar { display: none; }
        html { scrollbar-width: none; }
        html::-webkit-scrollbar { display: none; }
    </style>
    @stack('styles')
</head>
<body class="bg-gray-50 text-gray-900 dark:bg-[#0a0a0f] dark:text-gray-100 antialiased">
    <div id="app">
        @include('layouts.partials.header')
        <main class="min-h-screen">
            @yield('content')
        </main>
        @include('layouts.partials.footer')
        @include('layouts.partials.recaptcha')
        @include('layouts.partials.auth-modals')
        @include('layouts.partials.cookie-banner')
    </div>
    @if(config('ads.monetag.tag_url'))
    <script async data-cfasync="false" src="{{ config('ads.monetag.tag_url') }}"></script>
    @endif
    @if(config('ads.monetag.sdk_url'))
    <script async data-cfasync="false" src="{{ config('ads.monetag.sdk_url') }}" data-zone="{{ config('ads.monetag.zone_id') }}" data-sdk="{{ config('ads.monetag.sdk_function') ?: ('show_'.config('ads.monetag.zone_id')) }}"></script>
    @endif
    @if(config('ads.monetag.sw_enabled'))
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () {});
            });
        }
    </script>
    @endif
    @stack('scripts')
</body>
</html>
