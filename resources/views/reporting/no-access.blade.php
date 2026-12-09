<x-layouts.app :title="__('No accessible modules')">
    <x-ui.page-header :title="__('Welcome, :name.', ['name' => auth()->user()->name])" />

    <div class="card mt-6 border border-base-300 bg-base-100">
        <div class="card-body items-center p-10 text-center text-muted">
            {{ __('You do not have access to any module yet. Contact the administrator.') }}
        </div>
    </div>
</x-layouts.app>
