{{-- One permission checkbox in the role matrix. Adding a permission the actor lacks is blocked; removing is always allowed. --}}
@php
    $isChecked = $isSuperAdminRole || in_array($permission, $checkedPermissions, true);
    $isBlocked = $canUpdate && ! $isChecked && ! in_array($permission, $actorPermissions, true);
@endphp

@if ($isBlocked)
    <span class="tooltip" data-tip="{{ __('You do not have this permission') }}">
@endif
<input
    type="checkbox"
    name="permissions[]"
    value="{{ $permission }}"
    class="checkbox checkbox-primary checkbox-sm"
    aria-label="{{ $label ?? \App\Domains\Access\Support\PermissionRegistry::label($permission) }}"
    @checked($isChecked)
    @disabled($isBlocked)
    @if ($isBlocked) title="{{ __('You do not have this permission') }}" @endif
/>
@if ($isBlocked)
    </span>
@endif
