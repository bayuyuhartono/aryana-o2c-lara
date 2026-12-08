@php
    use App\Domains\Access\Enums\PermissionAction;
    use App\Domains\Access\Enums\PermissionModule;

    $checkedPermissions = (array) old('permissions', $grantedPermissions);
@endphp

<x-layouts.app :title="__('Permissions of the :role role', ['role' => $role->label()])">
    <x-ui.page-header :title="__('Permissions of the :role role', ['role' => $role->label()])">
        <a href="{{ route('roles.index') }}" class="btn btn-ghost">{{ __('Back') }}</a>
    </x-ui.page-header>

    @if ($isSuperAdminRole)
        <div role="alert" class="alert alert-info alert-soft">
            <span>{{ __('Super Admin always has every permission, so this matrix cannot be changed.') }}</span>
        </div>
    @elseif ($actorHoldsRole && ! $canUpdate)
        <div role="alert" class="alert alert-info alert-soft">
            <span>{{ __('You cannot change the permissions of a role you hold yourself.') }}</span>
        </div>
    @elseif (! $canUpdate)
        <div role="alert" class="alert alert-info alert-soft">
            <span>{{ __('You can only view the permissions of this role.') }}</span>
        </div>
    @else
        <p class="text-sm text-muted">{{ __('You can only add permissions you hold yourself. Removing permissions is always allowed.') }}</p>
    @endif

    <form method="POST" action="{{ route('roles.permissions.update', $role) }}" class="flex flex-col gap-4">
        @csrf
        @method('PUT')

        @if ($errors->has('permissions') || $errors->has('permissions.*'))
            <div role="alert" class="alert alert-error alert-soft">
                <ul class="list-inside list-disc">
                    @foreach (array_merge($errors->get('permissions'), ...array_values($errors->get('permissions.*'))) as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <fieldset @disabled(! $canUpdate) class="flex flex-col gap-4">
            <x-ui.table>
                <x-slot:head>
                    <th>{{ __('Module') }}</th>
                    @foreach (PermissionAction::cases() as $permissionAction)
                        <th class="text-center">{{ $permissionAction->label() }}</th>
                    @endforeach
                </x-slot:head>

                @foreach ($matrix as $module => $actions)
                    <tr>
                        <th class="whitespace-nowrap">{{ PermissionModule::from($module)->label() }}</th>
                        @foreach ($actions as $action => $permission)
                            <td class="text-center">
                                @include('access.roles._permission-checkbox', ['label' => null])
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </x-ui.table>

            <div class="card border border-base-300 bg-base-100">
                <div class="card-body gap-3">
                    <h2 class="card-title text-base">{{ __('Special permissions') }}</h2>
                    @foreach ($special as $permission => $label)
                        <div class="flex items-center gap-3">
                            @include('access.roles._permission-checkbox', ['label' => $label])
                            <span>{{ $label }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            @if ($canUpdate)
                <div class="flex justify-end gap-2">
                    <a href="{{ route('roles.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                    <button type="submit" class="btn btn-primary">{{ __('Save role permissions') }}</button>
                </div>
            @endif
        </fieldset>
    </form>
</x-layouts.app>
