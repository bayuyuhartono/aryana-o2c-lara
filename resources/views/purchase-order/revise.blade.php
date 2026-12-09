<x-layouts.app :title="__('Revise :number', ['number' => $purchaseOrder->display_number])">
    <x-ui.page-header :title="__('Revise :number', ['number' => $purchaseOrder->display_number])" :subtitle="__('The current version stays available in the revision history.')" />

    @if ($syncSkipped)
        <div role="status" class="alert alert-info alert-soft">{{ __('Master data sync will not run because you do not have the permission.') }}</div>
    @endif

    <form method="POST" action="{{ route('purchase-orders.revisions.store', $purchaseOrder) }}" class="card border border-base-300 bg-base-100">
        @csrf
        <div class="card-body">
            <x-ui.textarea-field name="reason" :label="__('Revision reason')" required />

            @include('purchase-order._form', ['revising' => true])

            <div class="card-actions justify-end">
                <a href="{{ route('purchase-orders.show', $purchaseOrder) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save revision') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
