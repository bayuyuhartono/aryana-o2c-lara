@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="acm">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-base-200 text-base-content">
    <div class="drawer lg:drawer-open">
        <input id="app-drawer" type="checkbox" class="drawer-toggle" />

        <div class="drawer-content flex min-h-screen flex-col">
            <nav class="navbar gap-2 border-b border-base-300 bg-base-100 px-4">
                <div class="flex-none lg:hidden">
                    <label for="app-drawer" class="btn btn-square btn-ghost" aria-label="{{ __('Open menu') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                    </label>
                </div>
                <div class="flex-1">
                    @if ($title)
                        <span class="font-semibold">{{ $title }}</span>
                    @endif
                </div>
                <div class="flex flex-none items-center gap-3">
                    <span class="hidden text-sm text-muted sm:inline">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost btn-sm">{{ __('Log out') }}</button>
                    </form>
                </div>
            </nav>

            <main class="flex flex-col gap-6 p-4 lg:p-8">
                <x-ui.flash />
                {{ $slot }}
            </main>
        </div>

        <div class="drawer-side z-20">
            <label for="app-drawer" class="drawer-overlay" aria-label="{{ __('Close menu') }}"></label>
            <aside class="min-h-full w-64 border-r border-base-300 bg-base-100">
                <div class="px-6 py-5 text-lg font-bold text-primary">{{ config('app.name') }}</div>
                <x-ui.sidebar-menu />
            </aside>
        </div>
    </div>
</body>
</html>
