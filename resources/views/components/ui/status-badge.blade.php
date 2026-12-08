{{--
    Pakai enum status:   <x-ui.status-badge :status="$invoice->status" />
      (enum menyediakan label() dan badgeClass() yang mengembalikan class lengkap, mis. 'badge-success')
    Atau manual:         <x-ui.status-badge tone="warning">Partial</x-ui.status-badge>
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
