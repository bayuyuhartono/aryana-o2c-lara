@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="acm">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-base-100 text-base-content">
    <div class="grid min-h-screen lg:grid-cols-2">
        {{-- Brand panel: large screens only. --}}
        <aside class="auth-pattern relative hidden flex-col justify-between overflow-hidden p-12 text-primary-content lg:flex" data-auth-panel>
            <x-ui.company-mark on-primary class="relative" />

            <div class="relative max-w-md">
                <h2 class="text-4xl font-bold leading-tight">{{ __('Quotation to payment in one flow') }}</h2>
                <p class="mt-4 text-primary-content/80">{{ __('Quotation, purchase order, delivery note, invoice and payment, all in one place.') }}</p>
            </div>

            <p class="relative text-sm text-primary-content/70">&copy; {{ now()->year }} {{ App\Domains\Shared\Print\CompanyProfile::toArray()['name'] }}</p>
        </aside>

        <main class="flex min-h-screen items-center justify-center px-5 py-10 sm:px-10">
            <div class="flex w-full max-w-md flex-col gap-6">
                {{-- Brand header: below the large breakpoint, where the panel is hidden. --}}
                <x-ui.company-mark class="lg:hidden" />

                {{ $slot }}
            </div>
        </main>
    </div>
</body>
</html>
