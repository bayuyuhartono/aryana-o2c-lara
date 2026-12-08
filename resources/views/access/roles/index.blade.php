@php
    use App\Domains\Access\Enums\DefaultRole;
@endphp

<x-layouts.app :title="__('Roles & permissions')">
    <x-ui.page-header :title="__('Roles & permissions')" :subtitle="__('Set the permissions of each role. Per-user overrides are managed from the Users page.')" />

    <x-ui.table :empty="$roles->isEmpty()" :empty-message="__('No roles yet.')">
        <x-slot:head>
            <th>{{ __('Role') }}</th>
            <th class="text-right">{{ __('Users') }}</th>
            <th class="text-right">{{ __('Permissions') }}</th>
            <th><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        @foreach ($roles as $role)
            @php($isSuperAdminRole = $role->name === DefaultRole::SuperAdmin->value)
            <tr>
                <td class="font-medium">{{ $role->label() }}</td>
                <td class="text-right tabular-nums">{{ $role->users_count }}</td>
                <td class="text-right tabular-nums">{{ $isSuperAdminRole ? __('All') : $role->permissions_count }}</td>
                <td class="text-right">
                    <a href="{{ route('roles.permissions.edit', $role) }}" class="btn btn-ghost btn-sm">
                        {{ ! $isSuperAdminRole && auth()->user()->can('update', $role) ? __('Edit permissions') : __('View permissions') }}
                    </a>
                </td>
            </tr>
        @endforeach
    </x-ui.table>
</x-layouts.app>
