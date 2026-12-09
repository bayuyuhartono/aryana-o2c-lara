<x-layouts.app :title="__('New quotation')">
    <x-ui.page-header :title="__('New quotation')" :subtitle="__('Totals are calculated when the draft is saved.')" />

    <form method="POST" action="{{ route('quotations.store') }}" class="card border border-base-300 bg-base-100">
        @csrf
        <div class="card-body">
            @include('quotation._form')

            <div class="card-actions justify-end">
                <a href="{{ route('quotations.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
