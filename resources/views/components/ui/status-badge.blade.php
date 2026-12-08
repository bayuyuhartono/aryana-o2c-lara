{{--
    With a status enum:  <x-ui.status-badge :status="$invoice->status" />
      (the enum implements HasStatusBadge: label() and badgeClass(), which returns a full class such as 'badge-success')
    Manually:            <x-ui.status-badge tone="warning">{{ __('Partial') }}</x-ui.status-badge>
--}}
@props([
    'status' => null,
    'tone' => 'neutral',
])

@php
    $toneClass = $status?->badgeClass() ?? match ($tone) {
        'primary' => 'badge-primary',
        'info' => 'badge-info',
        'success' => 'badge-success',
        'warning' => 'badge-warning',
        'error' => 'badge-error',
        default => 'badge-neutral',
    };
@endphp

<span {{ $attributes->class(['badge badge-soft whitespace-nowrap', $toneClass]) }}>
    {{ $status?->label() ?? $slot }}
</span>
