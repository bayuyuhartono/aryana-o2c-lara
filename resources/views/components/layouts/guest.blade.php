@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="acm">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    <x-ui.favicons />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-base-200 p-4 text-base-content">
    <main class="flex w-full max-w-sm flex-col gap-4">
        <div class="text-center text-2xl font-bold text-primary">{{ config('app.name') }}</div>
        <x-ui.flash />
        {{ $slot }}
    </main>
</body>
</html>
