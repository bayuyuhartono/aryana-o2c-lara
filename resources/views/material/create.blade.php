<x-layouts.app :title="__('New material')">
    <x-ui.page-header :title="__('New material')" />

    <form method="POST" action="{{ route('materials.store') }}" class="card border border-base-300 bg-base-100">
        @csrf
        <div class="card-body">
            @include('material._form')

            <div class="card-actions justify-end">
                <a href="{{ route('materials.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
