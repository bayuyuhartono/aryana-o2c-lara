<x-layouts.app :title="__('Edit :name', ['name' => $user->name])">
    <x-ui.page-header :title="__('Edit :name', ['name' => $user->name])" />

    <form method="POST" action="{{ route('users.update', $user) }}" class="card border border-base-300 bg-base-100">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('access.users._form', ['user' => $user, 'showRole' => $canManageAccess])

            @unless ($canManageAccess)
                <p class="text-sm text-muted">{{ __('Your own role can only be changed by another authorized user.') }}</p>
            @endunless

            <div class="card-actions justify-end">
                <a href="{{ route('users.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
