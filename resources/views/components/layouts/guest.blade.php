@props(['title' => 'Welcome', 'lightOnly' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($lightOnly)
        <meta name="color-scheme" content="light">
    @endif
    <title>{{ $title }} | {{ brand_name() }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300..800;1,300..800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="bg-ink-50 text-ink-900 antialiased dark:bg-night-950 dark:text-ink-100">
    <div id="page-loader" aria-hidden="true">
        <div class="loader-dots" role="status" aria-label="Loading">
            <span></span>
            <span></span>
            <span></span>
        </div>
    </div>

    <x-toast-container />
    {{ $slot }}

    @php
        $flash = session('success') ? ['type' => 'success', 'message' => session('success')]
            : (session('error') ? ['type' => 'error', 'message' => session('error')]
            : (session('warning') ? ['type' => 'warning', 'message' => session('warning')]
            : (session('status') ? ['type' => 'info', 'message' => session('status')] : null)));
    @endphp
    @if ($lightOnly)
        <script>
            // Pages that get printed must stay on the light theme,
            // even when the app is set to dark mode.
            (() => {
                const strip = () => document.documentElement.classList.remove('dark');
                strip();
                document.addEventListener('DOMContentLoaded', strip);
                window.addEventListener('load', strip);
            })();
        </script>
    @endif

    @if ($flash)
        <script>
            window.addEventListener('DOMContentLoaded', () => {
                setTimeout(() => window.toast?.({!! json_encode($flash['message'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}, {!! json_encode($flash['type'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}), 60);
            });
        </script>
    @endif
</body>
</html>
