<x-layouts.app :title="__('New product')">
    <x-ui.page-header :title="__('New product')" />

    <form method="POST" action="{{ route('products.store') }}" class="card border border-base-300 bg-base-100">
        @csrf
        <div class="card-body">
            @include('product._form')

            <div class="card-actions justify-end">
                <a href="{{ route('products.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
