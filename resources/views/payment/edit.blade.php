<x-layouts.app :title="__('Edit pending payment')">
    <x-ui.page-header :title="__('Edit pending payment')" :subtitle="__('For invoice :number', ['number' => $invoice->number])" />

    <form method="POST" action="{{ route('payments.update', $payment) }}" class="card border border-base-300 bg-base-100">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('payment._form')

            <div class="card-actions justify-end">
                <a href="{{ route('payments.show', $payment) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
