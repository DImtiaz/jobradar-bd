<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{-- Slots are already escaped HTML: print them as-is, decode before trimming. --}}
        <title>@isset($title){{ $title }} · @endisset{{ config('app.name', 'JobRadar BD') }}</title>
        <meta name="description" content="{{ isset($description) ? Str::limit(trim(html_entity_decode(strip_tags((string) $description), ENT_QUOTES)), 160) : 'Search tech jobs in Bangladesh by skill, salary and work mode, and get email alerts for new matches.' }}">
        <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
        @if (request()->routeIs('admin.*', 'profile.*', 'saved-searches.*', 'dashboard'))<meta name="robots" content="noindex">@endif

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen bg-gray-100">
            @include('layouts.navigation')

            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <!-- Page Content -->
            <main>
                @if (session('success') || session('error'))
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                        <div @class(['rounded-md px-4 py-3 text-sm', 'bg-green-50 text-green-800' => session('success'), 'bg-red-50 text-red-800' => session('error')])>
                            {{ session('success') ?? session('error') }}
                        </div>
                    </div>
                @endif
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
