@php
    use App\Domains\Shared\Support\Rupiah;

    $header = $revision->snapshot['header'];
    $title = $header['display_number'];
@endphp

<x-layouts.app :title="$title">
    <x-ui.page-header :title="$title" :subtitle="__('Superseded version, read only.')">
        <a href="{{ route('purchase-orders.show', $purchaseOrder) }}" class="btn btn-ghost btn-sm">{{ __('Back') }}</a>
    </x-ui.page-header>

    <div class="card border border-base-300 bg-base-100">
        <dl class="card-body grid gap-4 sm:grid-cols-4">
            <div><dt class="text-muted">{{ __('Replaced on') }}</dt><dd>{{ $revision->revised_at->format('d/m/Y H:i') }}</dd></div>
            <div><dt class="text-muted">{{ __('User') }}</dt><dd>{{ $revision->revisedBy?->name ?? '—' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-muted">{{ __('Revision reason') }}</dt><dd class="whitespace-pre-line">{{ $revision->reason }}</dd></div>
            <div><dt class="text-muted">{{ __('Customer PO number') }}</dt><dd>{{ $header['customer_po_number'] ?? '—' }}</dd></div>
            <div><dt class="text-muted">{{ __('Payment term (days)') }}</dt><dd>{{ $header['payment_term_days'] ?? '—' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-muted">{{ __('Notes') }}</dt><dd class="whitespace-pre-line">{{ $header['notes'] ?? '—' }}</dd></div>
        </dl>
    </div>

    @foreach ($revision->snapshot['items'] as $item)
        <x-ui.table>
            <x-slot:head>
                <th colspan="2">{{ $item['product_code'] }} · {{ $item['product_name'] }}</th>
                <th class="text-right">{{ $item['quantity'] }} × {{ Rupiah::format($item['unit_price']) }}</th>
                <th class="text-right">{{ Rupiah::format($item['line_subtotal']) }}</th>
            </x-slot:head>
            @foreach ($item['materials'] as $material)
                <tr>
                    <td>{{ $material['material_code'] }}</td>
                    <td>{{ $material['material_name'] }}</td>
                    <td class="text-right">{{ (float) $material['quantity_per_unit'] }} {{ $material['unit'] }}</td>
                    <td class="text-right">{{ Rupiah::format($material['unit_price']) }}</td>
                </tr>
            @endforeach
        </x-ui.table>
    @endforeach

    <div class="card ml-auto w-full max-w-md border border-base-300 bg-base-100">
        <dl class="card-body gap-2">
            @foreach (['subtotal' => __('Subtotal'), 'discount_amount' => __('Discount'), 'tax_base' => __('Tax base'), 'vat_amount' => __('VAT'), 'grand_total' => __('Total'), 'income_tax23_amount' => __('Income Tax Art. 23'), 'amount_due' => __('Amount due'), 'material_cost_total' => __('Material cost')] as $key => $label)
                <div class="flex justify-between gap-4"><dt>{{ $label }}</dt><dd class="font-medium">{{ Rupiah::format($header[$key]) }}</dd></div>
            @endforeach
        </dl>
    </div>
</x-layouts.app>
