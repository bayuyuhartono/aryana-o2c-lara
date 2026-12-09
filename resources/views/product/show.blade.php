@php
    use App\Domains\Shared\Support\Rupiah;
@endphp

<x-layouts.app :title="$product->name">
    <x-ui.page-header :title="$product->name" :subtitle="$product->code">
        <a href="{{ route('products.index') }}" class="btn btn-ghost btn-sm">{{ __('Back') }}</a>
        @can('update', $product)
            <a href="{{ route('products.edit', $product) }}" class="btn btn-sm">{{ __('Edit') }}</a>
        @endcan
        <x-ui.record-actions :record="$product" resource="products" :name="$product->name" />
    </x-ui.page-header>

    <div class="card border border-base-300 bg-base-100">
        <dl class="card-body grid gap-4 md:grid-cols-3">
            <div><dt class="text-sm text-muted">{{ __('Status') }}</dt><dd><x-ui.active-badge :active="$product->is_active" /></dd></div>
            <div><dt class="text-sm text-muted">{{ __('Standard selling price') }}</dt><dd class="tabular-nums">{{ Rupiah::format($product->standard_price) }}</dd></div>
            <div><dt class="text-sm text-muted">{{ __('Estimated cost per unit') }}</dt><dd class="font-semibold tabular-nums">{{ $lines->isEmpty() ? '—' : Rupiah::format($estimatedCost) }}</dd></div>
            <div class="md:col-span-3"><dt class="text-sm text-muted">{{ __('Specification') }}</dt><dd class="whitespace-pre-line">{{ $product->specification ?? '—' }}</dd></div>
        </dl>
    </div>

    <h2 class="text-lg font-semibold">{{ __('Bill of materials per 1 unit') }}</h2>

    @if ($hasInactiveMaterial)
        <x-product.inactive-material-warning />
    @endif

    @if ($lines->isEmpty())
        <div role="alert" class="alert alert-warning alert-soft">
            <span>{{ __('The BOM has not been filled in.') }}</span>
        </div>
    @else
        <x-ui.table>
            <x-slot:head>
                <th>{{ __('Code') }}</th>
                <th>{{ __('Material') }}</th>
                <th class="text-right">{{ __('Quantity per unit') }}</th>
                <th>{{ __('Unit') }}</th>
                <th class="text-right">{{ __('Latest unit price') }}</th>
                <th class="text-right">{{ __('Subtotal') }}</th>
            </x-slot:head>

            @foreach ($lines as ['line' => $line, 'subtotal' => $subtotal])
                <tr>
                    <td class="font-mono">{{ $line->code }}</td>
                    <td>{{ $line->name }}</td>
                    <td class="text-right tabular-nums">{{ str_replace('.', ',', (string) Brick\Math\BigDecimal::of($line->quantity)->strippedOfTrailingZeros()) }}</td>
                    <td>{{ $line->unit->label() }}</td>
                    <td class="text-right tabular-nums">{{ Rupiah::format($line->latest_price) }}</td>
                    <td class="text-right tabular-nums">{{ Rupiah::format($subtotal) }}</td>
                </tr>
            @endforeach

            <tr>
                <th colspan="5" class="text-right">{{ __('Estimated cost per unit') }}</th>
                <th class="text-right tabular-nums">{{ Rupiah::format($estimatedCost) }}</th>
            </tr>
        </x-ui.table>
    @endif
</x-layouts.app>
