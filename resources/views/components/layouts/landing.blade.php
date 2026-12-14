@props(['title' => null, 'description' => null])

@php
    $brandName = brand_name();
    $brandLogo = logo_url(brand_logo());
    $metaTitle = $title ? $title.' | '.$brandName : $brandName.' — Gym management software';
    $metaDescription = $description ?? 'Run memberships, attendance, payments and member progress in one calm workspace. Start with a free trial.';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light">
    <title>{{ $metaTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta name="theme-color" content="#101016">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $brandName }}">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta name="twitter:card" content="summary">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300..800;1,300..800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        // The public page always uses the light theme. The app theme store
        // starts with the saved or system theme, so clear it after it runs.
        (() => {
            const light = () => document.documentElement.classList.remove('dark');
            light();
            document.addEventListener('DOMContentLoaded', light);
            window.addEventListener('load', light);
        })();
    </script>
    @stack('head')
</head>
<body class="bg-white text-ink-900 antialiased">
    <a href="#main"
       class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-ink-950 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white">
        Skip to content
    </a>

    {{ $slot }}

    @stack('scripts')
</body>
</html>
