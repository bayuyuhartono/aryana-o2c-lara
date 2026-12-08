@php
    use App\Domains\Access\Enums\PermissionAction;
    use App\Domains\Access\Enums\PermissionModule;
    use App\Domains\Access\Support\PermissionRegistry;

    $choices = ['inherit' => __('Follow role'), 'grant' => __('Allow'), 'revoke' => __('Deny')];
@endphp

<x-layouts.app :title="__('Permissions for :name', ['name' => $user->name])">
    <x-ui.page-header
        :title="__('Permissions for :name', ['name' => $user->name])"
        :subtitle="__('Role: :role. Overrides here replace the role permissions for this user only.', ['role' => $user->roles->first()?->label() ?? '—'])"
    >
        <a href="{{ route('users.index') }}" class="btn btn-ghost">{{ __('Back') }}</a>
    </x-ui.page-header>

    @unless ($user->is_active)
        <div role="alert" class="alert alert-warning alert-soft">
            <span>{{ __('This user is inactive and has no permissions until reactivated.') }}</span>
        </div>
    @endunless

    <form method="POST" action="{{ route('users.permissions.update', $user) }}" class="flex flex-col gap-4">
        @csrf
        @method('PUT')

        @error('overrides')
            <div role="alert" class="alert alert-error alert-soft"><span>{{ $message }}</span></div>
        @enderror
        @if ($errors->has('overrides.*'))
            <div role="alert" class="alert alert-error alert-soft"><span>{{ __('Some choices were rejected. See the messages in the highlighted cells.') }}</span></div>
        @endif

        <x-ui.table>
            <x-slot:head>
                <th>{{ __('Module') }}</th>
                @foreach (PermissionAction::cases() as $permissionAction)
                    <th>{{ $permissionAction->label() }}</th>
                @endforeach
            </x-slot:head>

            @foreach ($matrix as $module => $actions)
                <tr>
                    <th class="whitespace-nowrap">{{ PermissionModule::from($module)->label() }}</th>
                    @foreach ($actions as $action => $permission)
                        <td>
                            <div class="flex min-w-32 flex-col gap-1">
                                <label class="sr-only" for="override-{{ $module }}-{{ $action }}">{{ PermissionRegistry::label($permission) }}</label>
                                <select id="override-{{ $module }}-{{ $action }}" name="overrides[{{ $module }}][{{ $action }}]" class="select select-xs w-full">
                                    @foreach ($choices as $value => $text)
                                        @include('access.users._override-option')
                                    @endforeach
                                </select>
                                <x-access.permission-source-badge :source="$permissions[$permission]['source']" class="badge-xs" />
                                @error("overrides.{$module}.{$action}")
                                    <p class="text-xs text-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </x-ui.table>

        <div class="card border border-base-300 bg-base-100">
            <div class="card-body gap-3">
                <h2 class="card-title text-base">{{ __('Special permissions') }}</h2>
                @foreach ($special as $permission => $label)
                    @php([$module, $action] = explode('.', $permission, 2))
                    <div class="flex flex-wrap items-center gap-3">
                        <label for="override-{{ $module }}-{{ $action }}" class="min-w-64">{{ $label }}</label>
                        <select id="override-{{ $module }}-{{ $action }}" name="overrides[{{ $module }}][{{ $action }}]" class="select select-sm w-40">
                            @foreach ($choices as $value => $text)
                                @include('access.users._override-option')
                            @endforeach
                        </select>
                        <x-access.permission-source-badge :source="$permissions[$permission]['source']" />
                        @error("overrides.{$module}.{$action}")
                            <p class="w-full text-sm text-error">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ route('users.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ __('Save permissions') }}</button>
        </div>
    </form>
</x-layouts.app>
