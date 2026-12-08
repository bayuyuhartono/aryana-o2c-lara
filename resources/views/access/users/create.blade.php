<x-layouts.app :title="__('New user')">
    <x-ui.page-header :title="__('New user')" />

    <form method="POST" action="{{ route('users.store') }}" class="card border border-base-300 bg-base-100">
        @csrf
        <div class="card-body">
            @include('access.users._form')

            <div class="card-actions justify-end">
                <a href="{{ route('users.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
