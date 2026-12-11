@props(['title' => null])

@php
    $user = auth()->user();
    $initials = Illuminate\Support\Str::of($user->name)->explode(' ')->filter()->take(2)
        ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
    $roleName = $user->roles->first()?->label();
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="acm">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    {{-- Restore the collapsed sidebar before the first paint so the layout does not jump. --}}
    <script>
        try { if (localStorage.getItem('acm.sidebar') === 'collapsed') { document.documentElement.classList.add('sidebar-collapsed'); } } catch (e) {}
    </script>
    <x-ui.favicons />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-base-200 text-base-content">
    <div class="drawer lg:drawer-open">
        <input id="app-drawer" type="checkbox" class="drawer-toggle" />

        <div class="drawer-content flex min-h-screen min-w-0 flex-col">
            <nav class="navbar sticky top-0 z-10 min-h-14 gap-2 border-b border-base-300 bg-base-100 px-3 lg:px-6">
                <div class="flex-none lg:hidden">
                    <label for="app-drawer" class="btn btn-square btn-ghost size-11" aria-label="{{ __('Open menu') }}">
                        <x-ui.icon name="bars-3" class="size-6" />
                    </label>
                </div>
                <div class="min-w-0 flex-1">
                    @if ($title)
                        <span class="block truncate text-lg font-semibold">{{ $title }}</span>
                    @endif
                </div>
            </nav>

            <main class="flex min-w-0 flex-col gap-6 p-4 lg:p-8">
                <x-ui.flash />
                {{ $slot }}
            </main>
        </div>

        <div class="drawer-side z-30">
            <label for="app-drawer" class="drawer-overlay" aria-label="{{ __('Close menu') }}"></label>
            <aside class="app-sidebar flex min-h-full w-72 max-w-[85vw] flex-col border-r border-base-300 bg-base-100 lg:w-64">
                <div class="sb-header flex items-center justify-between gap-2 border-b border-base-300 px-4 py-4">
                    <x-ui.company-mark class="sb-brand" :show-name="false" />

                    <button type="button" data-sidebar-toggle class="btn btn-ghost btn-sm btn-square hidden lg:inline-flex" aria-pressed="false" aria-label="{{ __('Collapse menu') }}" data-label-collapse="{{ __('Collapse menu') }}" data-label-expand="{{ __('Expand menu') }}">
                        <x-ui.icon name="chevron-double-left" class="sb-toggle-icon" />
                    </button>
                    <label for="app-drawer" class="btn btn-ghost btn-square size-11 lg:hidden" aria-label="{{ __('Close menu') }}">
                        <x-ui.icon name="x-mark" class="size-6" />
                    </label>
                </div>

                <nav class="flex-1 overflow-y-auto py-3" aria-label="{{ __('Main menu') }}">
                    <x-ui.sidebar-menu />
                </nav>

                <div class="sb-profile border-t border-base-300 p-3" data-profile-card>
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-highlight text-sm font-semibold text-primary" aria-hidden="true">{{ $initials }}</span>
                        <div class="sb-label min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold" data-profile-name>{{ $user->name }}</p>
                            @if ($roleName)
                                <p class="truncate text-xs text-muted" data-profile-role>{{ $roleName }}</p>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                            @csrf
                            <button type="submit" class="btn btn-ghost btn-square size-11 lg:size-9" title="{{ __('Log out') }}" aria-label="{{ __('Log out') }}">
                                <x-ui.icon name="arrow-right-start-on-rectangle" />
                            </button>
                        </form>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</body>
</html>
