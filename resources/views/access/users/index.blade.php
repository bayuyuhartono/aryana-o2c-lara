<x-layouts.app :title="__('Users')">
    <x-ui.page-header :title="__('Users')" :subtitle="__('Manage user accounts, roles and active status.')">
        @can('create', App\Models\User::class)
            <a href="{{ route('users.create') }}" class="btn btn-primary">{{ __('+ New user') }}</a>
        @endcan
    </x-ui.page-header>

    <form method="GET" action="{{ route('users.index') }}" class="join" role="search">
        <label for="search" class="sr-only">{{ __('Search users') }}</label>
        <input id="search" type="search" name="search" value="{{ $search }}" placeholder="{{ __('Search by name or email') }}" class="input join-item" />
        <button type="submit" class="btn join-item">{{ __('Search') }}</button>
        @if ($search !== '')
            <a href="{{ route('users.index') }}" class="btn btn-ghost join-item">{{ __('Reset') }}</a>
        @endif
    </form>

    <x-ui.table :empty="$users->isEmpty()" :empty-message="$search !== '' ? __('No users match your search.') : __('No users yet.')">
        <x-slot:head>
            <th>{{ __('Name') }}</th>
            <th>{{ __('Email') }}</th>
            <th>{{ __('Role') }}</th>
            <th>{{ __('Status') }}</th>
            <th><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        @foreach ($users as $user)
            <tr>
                <td class="font-medium">{{ $user->name }}</td>
                <td>{{ $user->email }}</td>
                <td>{{ $user->roles->first()?->label() ?? '—' }}</td>
                <td>
                    @if ($user->is_active)
                        <x-ui.status-badge tone="success">{{ __('Active') }}</x-ui.status-badge>
                    @else
                        <x-ui.status-badge>{{ __('Inactive') }}</x-ui.status-badge>
                    @endif
                </td>
                <td>
                    <div class="flex justify-end gap-2">
                        @can('update', $user)
                            <a href="{{ route('users.edit', $user) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
                        @endcan
                        @can('manageAccess', $user)
                            <a href="{{ route('users.permissions.edit', $user) }}" class="btn btn-ghost btn-sm">{{ __('Permissions') }}</a>
                            @if ($user->is_active)
                                <x-ui.confirm-modal
                                    :id="'deactivate-user-'.$user->id"
                                    :action="route('users.deactivate', $user)"
                                    method="PATCH"
                                    :title="__('Deactivate user?')"
                                    :message="__(':name will no longer be able to log in, and their current session will be ended.', ['name' => $user->name])"
                                    :trigger="__('Deactivate')"
                                    :confirm="__('Yes, deactivate')"
                                />
                            @else
                                <x-ui.confirm-modal
                                    :id="'activate-user-'.$user->id"
                                    :action="route('users.activate', $user)"
                                    method="PATCH"
                                    :title="__('Activate user?')"
                                    :message="__(':name will be able to log in again.', ['name' => $user->name])"
                                    :trigger="__('Activate')"
                                    :confirm="__('Yes, activate')"
                                    trigger-class="btn btn-success btn-soft btn-sm"
                                    confirm-class="btn btn-success"
                                />
                            @endif
                        @endcan
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $users->links() }}
</x-layouts.app>
