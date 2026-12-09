<x-layouts.app :title="__('Edit purchase order draft')">
    <x-ui.page-header :title="__('Edit purchase order draft')" :subtitle="__('Totals are calculated when the draft is saved.')" />

    <form method="POST" action="{{ route('purchase-orders.update', $purchaseOrder) }}" class="card border border-base-300 bg-base-100">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('purchase-order._form')

            <div class="card-actions justify-end">
                <a href="{{ route('purchase-orders.show', $purchaseOrder) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
