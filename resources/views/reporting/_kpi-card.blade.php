{{-- Vars: $label, $value (formatted), $key, $detail (optional), $previousValue (formatted, optional), $changes (array|null) --}}
<div class="card border border-base-300 bg-base-100">
    <div class="card-body gap-1 p-5">
        <p class="text-sm text-muted">{{ $label }}</p>
        <p class="text-2xl font-bold">{{ $value }}</p>
        @isset($detail)
            <p class="text-sm text-muted">{{ $detail }}</p>
        @endisset
        {{ $slot ?? '' }}
        @if ($changes !== null)
            @php($change = $changes[$key] ?? null)
            <div class="mt-1 flex items-center justify-between gap-2 border-t border-base-300 pt-2 text-sm">
                <span class="text-muted">{{ __('Last year') }}: {{ $previousValue }}</span>
                @if ($change === null)
                    <span class="badge badge-ghost">—</span>
                @else
                    <span @class(['badge badge-soft', 'badge-success' => $change > 0, 'badge-error' => $change < 0, 'badge-ghost' => $change == 0])>{{ $change > 0 ? '+' : '' }}{{ number_format($change, 1, ',', '.') }}%</span>
                @endif
            </div>
        @endif
    </div>
</div>
