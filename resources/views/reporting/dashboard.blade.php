<x-layouts.app :title="__('Dashboard')">
    <x-ui.page-header :title="__('Dashboard')" :subtitle="__('Welcome, :name.', ['name' => auth()->user()->name])" />

    <div class="card border border-base-300 bg-base-100">
        <div class="card-body items-center p-10 text-center text-muted">
            {{ __('KPI summaries and the document pipeline will appear here.') }}
        </div>
    </div>
</x-layouts.app>
