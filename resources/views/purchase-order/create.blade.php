<x-layouts.app :title="__('New purchase order')">
    <x-ui.page-header :title="__('New purchase order')" :subtitle="__('Totals are calculated when the draft is saved.')" />

    <form method="POST" action="{{ route('purchase-orders.store') }}" class="card border border-base-300 bg-base-100">
        @csrf
        <div class="card-body">
            @include('purchase-order._form')

            <div class="card-actions justify-end">
                <a href="{{ route('purchase-orders.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
