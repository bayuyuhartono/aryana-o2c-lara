<x-layouts.app :title="__('New delivery note')">
    <x-ui.page-header :title="__('New delivery note')" :subtitle="__('For purchase order :number', ['number' => $purchaseOrder->display_number])" />

    <form method="POST" action="{{ route('delivery-notes.store', $purchaseOrder) }}" class="card border border-base-300 bg-base-100">
        @csrf
        <div class="card-body">
            @include('delivery-note._form')

            <div class="card-actions justify-end">
                <a href="{{ route('purchase-orders.show', $purchaseOrder) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
