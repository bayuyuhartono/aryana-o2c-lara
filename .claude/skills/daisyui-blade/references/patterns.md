# Pola halaman CRUD

Contoh domain `Order`. View di `resources/views/order/`.

## index.blade.php

```blade
<x-layouts.app title="Orders">
    <x-ui.page-header title="Orders" subtitle="Semua sales order">
        <a href="{{ route('orders.create') }}" class="btn btn-primary">+ Order baru</a>
    </x-ui.page-header>

    <div class="card bg-base-100 shadow-sm">
        <div class="card-body p-0">
            @if ($orders->isEmpty())
                <div class="p-10 text-center text-base-content/70">
                    Belum ada order.
                    <a href="{{ route('orders.create') }}" class="link link-primary">Buat order pertama</a>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="table table-zebra">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Customer</th>
                                <th class="text-right">Total</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($orders as $order)
                                <tr>
                                    <td class="font-mono">{{ $order->number }}</td>
                                    <td>{{ $order->customer->name }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($order->total, 0, ',', '.') }}</td>
                                    <td>
                                        <span class="badge badge-soft {{ $order->status->badgeClass() }}">{{ $order->status->label() }}</span>
                                    </td>
                                    <td class="text-right">
                                        <a href="{{ route('orders.show', $order) }}" class="btn btn-ghost btn-sm">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{ $orders->links() }}
</x-layouts.app>
```

`$order->customer` harus di-eager-load di controller (`->with('customer')`).

## _form.blade.php (dipakai create & edit)

```blade
@props(['order' => null, 'customers'])

<div class="grid gap-4 md:grid-cols-2">
    <fieldset class="fieldset">
        <label class="fieldset-legend" for="customer_id">Customer</label>
        <select id="customer_id" name="customer_id" @class(['select w-full', 'select-error' => $errors->has('customer_id')])>
            <option value="" disabled @selected(! old('customer_id', $order?->customer_id))>Pilih customer</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->id }}" @selected(old('customer_id', $order?->customer_id) == $customer->id)>{{ $customer->name }}</option>
            @endforeach
        </select>
        @error('customer_id') <p class="label text-error">{{ $message }}</p> @enderror
    </fieldset>

    <x-ui.field name="reference" label="Referensi PO" :value="$order?->reference" hint="Opsional" />
</div>
```

## create.blade.php

```blade
<x-layouts.app title="Order baru">
    <x-ui.page-header title="Order baru" />

    <form method="POST" action="{{ route('orders.store') }}" class="card bg-base-100 shadow-sm">
        @csrf
        <div class="card-body">
            @include('order._form', ['customers' => $customers])

            <div class="card-actions justify-end">
                <a href="{{ route('orders.index') }}" class="btn btn-ghost">Batal</a>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </div>
    </form>
</x-layouts.app>
```

`edit.blade.php` sama, dengan `action="{{ route('orders.update', $order) }}"`, `@method('PUT')`, dan `'order' => $order` ke partial.

## show.blade.php

```blade
<x-layouts.app :title="$order->number">
    <x-ui.page-header :title="'Order '.$order->number">
        <a href="{{ route('orders.edit', $order) }}" class="btn btn-sm">Edit</a>
        <x-ui.confirm-delete :action="route('orders.destroy', $order)" id="delete-order" />
    </x-ui.page-header>

    <div class="stats stats-vertical lg:stats-horizontal bg-base-100 shadow-sm w-full">
        <div class="stat">
            <div class="stat-title">Status</div>
            <div class="stat-value text-lg">
                <span class="badge badge-soft {{ $order->status->badgeClass() }}">{{ $order->status->label() }}</span>
            </div>
        </div>
        <div class="stat">
            <div class="stat-title">Total</div>
            <div class="stat-value text-lg tabular-nums">{{ number_format($order->total, 0, ',', '.') }}</div>
        </div>
    </div>
</x-layouts.app>
```

## Enum status → badge

Di `app/Domains/Order/Enums/OrderStatus.php`. Class ditulis lengkap supaya Tailwind menemukannya:

```php
public function label(): string
{
    return match ($this) {
        self::Draft => 'Draft',
        self::Confirmed => 'Dikonfirmasi',
        self::Cancelled => 'Dibatalkan',
    };
}

public function badgeClass(): string
{
    return match ($this) {
        self::Draft => 'badge-neutral',
        self::Confirmed => 'badge-success',
        self::Cancelled => 'badge-error',
    };
}
```

Pemetaan warna status yang dipakai di semua domain (supaya konsisten):

| Arti | Class |
|---|---|
| draft / belum diproses | `badge-neutral` |
| menunggu / jatuh tempo dekat | `badge-warning` |
| berjalan / terkirim | `badge-info` |
| selesai / lunas / disetujui | `badge-success` |
| batal / gagal / overdue | `badge-error` |
