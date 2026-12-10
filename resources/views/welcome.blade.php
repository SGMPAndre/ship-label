<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>ShipLabel</title>
        <link rel="icon" type="image/svg+xml" href="{{ asset('shiplabel.svg') }}">
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite('resources/css/app.css')
            @fonts
        @endif
    </head>
    <body class="min-h-dvh">
        <header class="border-b border-line bg-surface">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-7 lg:px-9">
                <a href="{{ url('/') }}" class="inline-flex items-center gap-3 rounded-lg font-semibold tracking-tight">
                    <img src="{{ asset('shiplabel.svg') }}" alt="" width="36" height="36">
                    <span class="text-lg">ShipLabel</span>
                </a>
                @guest
                    <a class="button-secondary" href="{{ route('login') }}">Log in</a>
                @endguest
            </div>
        </header>
        <main class="mx-auto max-w-6xl px-4 py-12 sm:px-7 sm:py-20 lg:px-9">
            <section class="panel page-enter max-w-2xl space-y-5 px-6 py-9 sm:p-12">
                <span class="inline-flex items-center gap-2 rounded-full bg-accent-soft px-3 py-1 text-xs font-semibold text-accent-text">
                    <span class="size-1.5 rounded-full bg-accent"></span> Test mode
                </span>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-5xl">USPS shipping labels</h1>
                <p class="max-w-md leading-7 text-muted">Get a quote for a domestic shipment, generate a printable test label, and find your saved labels in one place.</p>
                @auth
                    <a href="{{ route('dashboard') }}" class="button-primary">Create Shipment</a>
                    <a href="{{ route('labels.index') }}" class="text-link ml-3 inline-block">Shipping Label History</a>
                @else
                    <a href="{{ route('register') }}" class="button-primary">Create an account</a>
                @endauth
            </section>
        </main>
    </body>
</html>
