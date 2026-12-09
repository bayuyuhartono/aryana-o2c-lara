<x-layouts.app :title="__('Record payment')">
    <x-ui.page-header :title="__('Record payment')" :subtitle="__('For invoice :number', ['number' => $invoice->number])" />

    <form method="POST" action="{{ route('payments.store', $invoice) }}" class="card border border-base-300 bg-base-100">
        @csrf
        <div class="card-body">
            @include('payment._form')

            <div class="card-actions justify-end">
                <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
