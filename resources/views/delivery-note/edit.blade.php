<x-layouts.app :title="__('Edit delivery note draft')">
    <x-ui.page-header :title="__('Edit delivery note draft')" :subtitle="__('For purchase order :number', ['number' => $purchaseOrder->display_number])" />

    <form method="POST" action="{{ route('delivery-notes.update', $deliveryNote) }}" class="card border border-base-300 bg-base-100">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('delivery-note._form')

            <div class="card-actions justify-end">
                <a href="{{ route('delivery-notes.show', $deliveryNote) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
