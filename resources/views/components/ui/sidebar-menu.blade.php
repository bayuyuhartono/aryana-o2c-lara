{{--
    Menu modul sesuai docs/plan.md. Modul yang belum dibuat ditampilkan nonaktif;
    ganti jadi <a href="{{ route(...) }}"> saat route modulnya sudah ada.
--}}
@php
    $groups = [
        'Transaksi' => ['Quotation', 'Purchase Order', 'Surat Jalan', 'Invoice', 'Pembayaran'],
        'Master Data' => ['Klien', 'Produk', 'Material'],
        'Laporan' => ['Laporan'],
        'Pengaturan' => ['Pengguna & Akses'],
    ];
@endphp

<ul class="menu w-full gap-1 px-3">
    <li>
        <a href="{{ route('dashboard') }}" @class(['menu-active' => request()->routeIs('dashboard')])>Dashboard</a>
    </li>

    @foreach ($groups as $group => $items)
        <li class="menu-title mt-2">{{ $group }}</li>
        @foreach ($items as $item)
            <li class="menu-disabled">
                <span class="justify-between">
                    {{ $item }}
                    <span class="badge badge-ghost badge-xs">Segera</span>
                </span>
            </li>
        @endforeach
    @endforeach
</ul>
