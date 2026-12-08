<x-layouts.app title="Dashboard">
    <x-ui.page-header title="Dashboard" :subtitle="'Selamat datang, '.auth()->user()->name.'.'" />

    <div class="card border border-base-300 bg-base-100">
        <div class="card-body items-center p-10 text-center text-muted">
            Ringkasan KPI dan pipeline dokumen akan tampil di sini.
        </div>
    </div>
</x-layouts.app>
