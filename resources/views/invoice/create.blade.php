<x-layouts.app :title="__('New invoice')">
    <x-ui.page-header :title="__('New invoice')" :subtitle="__('For purchase order :number', ['number' => $purchaseOrder->display_number])" />

    <form method="POST" action="{{ route('invoices.store', $purchaseOrder) }}" class="card border border-base-300 bg-base-100">
        @csrf
        <div class="card-body">
            @include('invoice._form')

            <div class="card-actions justify-end">
                <a href="{{ route('purchase-orders.show', $purchaseOrder) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
