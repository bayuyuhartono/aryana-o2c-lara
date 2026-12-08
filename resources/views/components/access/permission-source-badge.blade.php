{{-- Effective permission and where it comes from, based on PermissionResolver::source(). --}}
@props(['source'])

@php
    [$tone, $text] = match ($source) {
        'super_admin' => ['success', __('Allowed (Super Admin)')],
        'grant' => ['success', __('Allowed (override)')],
        'role' => ['success', __('Allowed (from role)')],
        'revoke' => ['error', __('Denied (override)')],
        'inactive' => ['error', __('Denied (inactive user)')],
        default => ['neutral', __('No permission')],
    };
@endphp

<x-ui.status-badge :tone="$tone" {{ $attributes->merge(['data-source' => $source]) }}>{{ $text }}</x-ui.status-badge>
