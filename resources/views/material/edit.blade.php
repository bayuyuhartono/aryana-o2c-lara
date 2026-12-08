<x-layouts.app :title="__('Edit :name', ['name' => $material->name])">
    <x-ui.page-header :title="__('Edit :name', ['name' => $material->name])" :subtitle="__('The price is changed from the material detail page.')" />

    <form method="POST" action="{{ route('materials.update', $material) }}" class="card border border-base-300 bg-base-100">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('material._form')

            <div class="card-actions justify-end">
                <a href="{{ route('materials.show', $material) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
