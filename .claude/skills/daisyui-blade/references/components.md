# Komponen Blade bersama — template

Semua di `resources/views/components/`. Anonymous component (tanpa class PHP) cukup untuk semuanya.

## layouts/app.blade.php

```blade
@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-base-200 text-base-content">
    <div class="drawer lg:drawer-open">
        <input id="app-drawer" type="checkbox" class="drawer-toggle" />

        <div class="drawer-content flex flex-col">
            <nav class="navbar bg-base-100 border-b border-base-300 lg:hidden">
                <label for="app-drawer" class="btn btn-square btn-ghost" aria-label="Buka menu">☰</label>
                <span class="text-lg font-semibold">{{ config('app.name') }}</span>
            </nav>

            <main class="p-4 lg:p-8 space-y-6">
                <x-ui.flash />
                {{ $slot }}
            </main>
        </div>

        <div class="drawer-side">
            <label for="app-drawer" class="drawer-overlay" aria-label="Tutup menu"></label>
            <aside class="min-h-full w-64 bg-base-100 border-r border-base-300">
                <div class="p-4 text-lg font-bold">{{ config('app.name') }}</div>
                <ul class="menu w-full">
                    <li><a href="{{ route('orders.index') }}" @class(['menu-active' => request()->routeIs('orders.*')])>Orders</a></li>
                    {{-- tambahkan menu per domain di sini --}}
                </ul>
            </aside>
        </div>
    </div>
</body>
</html>
```

Kalau route menu belum ada, jangan tulis `route()`-nya dulu (akan error) — tambahkan saat domainnya dibuat.

## ui/flash.blade.php

```blade
@if (session('success'))
    <div role="alert" class="alert alert-success alert-soft">
        <span>{{ session('success') }}</span>
    </div>
@endif

@if (session('error'))
    <div role="alert" class="alert alert-error alert-soft">
        <span>{{ session('error') }}</span>
    </div>
@endif
```

## ui/field.blade.php

```blade
@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'hint' => null,
])

<fieldset class="fieldset">
    <label class="fieldset-legend" for="{{ $name }}">{{ $label }}</label>

    <input
        id="{{ $name }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ old($name, $value) }}"
        {{ $attributes->class(['input w-full', 'input-error' => $errors->has($name)]) }}
    />

    @error($name)
        <p class="label text-error">{{ $message }}</p>
    @elseif ($hint)
        <p class="label">{{ $hint }}</p>
    @enderror
</fieldset>
```

Untuk `select` / `textarea` buat varian `ui/select-field` dan `ui/textarea-field` dengan pola sama (`select w-full` / `textarea w-full`, `select-error` / `textarea-error`).

## ui/page-header.blade.php

```blade
@props(['title', 'subtitle' => null])

<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold">{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-base-content/70">{{ $subtitle }}</p>
        @endif
    </div>
    <div class="flex gap-2">{{ $slot }}</div>
</div>
```

## ui/confirm-delete.blade.php

```blade
@props(['action', 'id', 'message' => 'Data ini akan dihapus permanen.'])

<button type="button" class="btn btn-error btn-sm btn-soft" onclick="{{ $id }}.showModal()">Hapus</button>

<dialog id="{{ $id }}" class="modal">
    <div class="modal-box">
        <h3 class="text-lg font-bold">Yakin hapus?</h3>
        <p class="py-4">{{ $message }}</p>
        <div class="modal-action">
            <form method="dialog"><button class="btn btn-ghost">Batal</button></form>
            <form method="POST" action="{{ $action }}">
                @csrf
                @method('DELETE')
                <button class="btn btn-error">Hapus</button>
            </form>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>
```

`id` harus unik per baris, mis. `id="delete-order-{{ $order->id }}"`.

## Pagination

`$paginator->links()` bawaan Laravel memakai view Tailwind polos. Supaya senada dengan daisyUI, publish lalu ubah ke `join`:

```bash
php artisan vendor:publish --tag=laravel-pagination --no-interaction
```

Edit `resources/views/vendor/pagination/tailwind.blade.php` memakai `join` + `join-item btn btn-sm` (halaman aktif `btn-active`). Lakukan sekali, saat halaman ber-pagination pertama dibuat.
