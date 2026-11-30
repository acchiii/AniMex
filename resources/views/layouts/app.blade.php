<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name', 'AniMex'))</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />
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
