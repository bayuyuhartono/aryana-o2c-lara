@props(['active'])

@if ($active)
    <x-ui.status-badge tone="success">{{ __('Active') }}</x-ui.status-badge>
@else
    <x-ui.status-badge>{{ __('Inactive') }}</x-ui.status-badge>
@endif
