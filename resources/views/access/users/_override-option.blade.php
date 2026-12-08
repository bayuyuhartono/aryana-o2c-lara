@php($isBlockedGrant = $value === 'grant' && ! $permissions[$permission]['canGrant'])
<option
    value="{{ $value }}"
    @selected(old("overrides.{$module}.{$action}", $permissions[$permission]['choice']) === $value)
    @disabled($isBlockedGrant)
    @if ($isBlockedGrant) title="{{ __('You do not have this permission') }}" @endif
>{{ $text }}{{ $isBlockedGrant ? ' ('.__('You do not have this permission').')' : '' }}</option>
