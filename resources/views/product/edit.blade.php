<x-layouts.app :title="__('Edit :name', ['name' => $product->name])">
    <x-ui.page-header :title="__('Edit :name', ['name' => $product->name])" />

    <form method="POST" action="{{ route('products.update', $product) }}" class="card border border-base-300 bg-base-100">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('product._form')

            <div class="card-actions justify-end">
                <a href="{{ route('products.show', $product) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
