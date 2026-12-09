@php
    use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
    use App\Domains\Shared\Support\Rupiah;

    $title = $purchaseOrder->display_number ?? __('Draft #:id', ['id' => $purchaseOrder->id]);
    $isDraft = $purchaseOrder->status === PurchaseOrderStatus::Draft;
    $isIssued = $purchaseOrder->status === PurchaseOrderStatus::Issued;
    // Ticked lines are only synced when the user issuing or revising holds the permission.
    $syncSkipped = $purchaseOrder->items->contains('sync_bom_to_master', true) && ! auth()->user()->can('material.sync_master');
    $percent = fn (?string $rate): string => $rate === null ? '' : ' ('.rtrim(rtrim($rate, '0'), '.').'%)';
@endphp

<x-layouts.app :title="$title">
    <x-ui.page-header :title="$title" :subtitle="$customer['company_name']">
        <div class="flex flex-wrap items-center justify-end gap-2">
            <a href="{{ route('purchase-orders.index') }}" class="btn btn-ghost btn-sm">{{ __('Back') }}</a>
            @if ($isDraft)
                @can('update', $purchaseOrder)
                    <a href="{{ route('purchase-orders.edit', $purchaseOrder) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
                    <x-ui.confirm-modal id="issue-order" :action="route('purchase-orders.issue', $purchaseOrder)" method="POST"
                        :title="__('Issue purchase order?')" :message="$syncSkipped
                            ? __('It gets a number; later changes need a revision.').' '.__('Master data sync will not run because you do not have the permission.')
                            : __('It gets a number; later changes need a revision. Ticked lines update the master data.')"
                        :trigger="__('Issue')" :confirm="__('Yes, issue')" trigger-class="btn btn-primary btn-sm" confirm-class="btn btn-primary" />
                @endcan
                @can('delete', $purchaseOrder)
                    <x-ui.confirm-modal id="delete-order" :action="route('purchase-orders.destroy', $purchaseOrder)" :trigger="__('Delete draft')" />
                @endcan
            @endif
            @if ($purchaseOrder->status !== PurchaseOrderStatus::Draft)
                @can('delivery.read')
                    <a href="{{ route('delivery-notes.index', ['purchase_order_id' => $purchaseOrder->id]) }}" class="btn btn-ghost btn-sm">{{ __('View delivery notes') }}</a>
                @endcan
                @can('invoice.read')
                    <a href="{{ route('invoices.index', ['purchase_order_id' => $purchaseOrder->id]) }}" class="btn btn-ghost btn-sm">{{ __('View invoices') }}</a>
                @endcan
            @endif
            @if ($isIssued)
                @can('update', $purchaseOrder)
                    <a href="{{ route('purchase-orders.revise', $purchaseOrder) }}" class="btn btn-primary btn-sm">{{ __('Revise') }}</a>
                @endcan
                {{-- Routes owned by the invoice domain. --}}
                @can('invoice.create')
                    @if ($purchaseOrder->items->contains(fn ($item): bool => $item->delivered_quantity > $item->invoiced_quantity))
                        <a href="{{ route('invoices.create', $purchaseOrder) }}" class="btn btn-sm">{{ __('Create invoice') }}</a>
                    @endif
                @endcan
                {{-- Routes owned by the delivery domain. --}}
                @can('delivery.create')
                    @if ($purchaseOrder->items->contains(fn ($item): bool => $item->delivered_quantity < $item->quantity))
                        <a href="{{ route('delivery-notes.create', $purchaseOrder) }}" class="btn btn-sm">{{ __('Create delivery note') }}</a>
                    @endif
                @endcan
                @can('void', $purchaseOrder)
                    @include('quotation._reason-modal', ['id' => 'void-order', 'action' => route('purchase-orders.void', $purchaseOrder), 'title' => __('Void purchase order?'), 'trigger' => __('Void'), 'field' => 'void_reason', 'required' => true])
                @endcan
            @endif
        </div>
    </x-ui.page-header>

    @if ($errors->any())
        <div role="alert" class="alert alert-error alert-soft">
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="card border border-base-300 bg-base-100">
        <dl class="card-body grid gap-4 sm:grid-cols-4">
            <div><dt class="text-muted">{{ __('Status') }}</dt><dd><x-ui.status-badge :status="$purchaseOrder->status" /></dd></div>
            <div><dt class="text-muted">{{ __('Delivery status') }}</dt><dd><x-ui.status-badge :status="$purchaseOrder->delivery_status" /></dd></div>
            <div><dt class="text-muted">{{ __('Document date') }}</dt><dd class="font-medium">{{ $purchaseOrder->document_date->format('d/m/Y') }}</dd></div>
            <div><dt class="text-muted">{{ __('Customer PO number') }}</dt><dd class="font-medium">{{ $purchaseOrder->customer_po_number ?? '—' }}</dd></div>
            <div><dt class="text-muted">{{ __('Payment term (days)') }}</dt><dd>{{ $purchaseOrder->payment_term_days ?? '—' }}</dd></div>
            <div>
                <dt class="text-muted">{{ __('Quotation') }}</dt>
                <dd>
                    @if ($purchaseOrder->quotation)
                        @can('view', $purchaseOrder->quotation)
                            <a class="link" href="{{ route('quotations.show', $purchaseOrder->quotation) }}">{{ $purchaseOrder->quotation->number }}</a>
                        @else
                            {{ $purchaseOrder->quotation->number }}
                        @endcan
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div><dt class="text-muted">{{ __('Contact person') }}</dt><dd>{{ $customer['pic_name'] }}</dd></div>
            <div><dt class="text-muted">{{ __('Created by') }}</dt><dd>{{ $purchaseOrder->createdBy?->name ?? '—' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-muted">{{ __('Billing address') }}</dt><dd class="whitespace-pre-line">{{ $customer['billing_address'] }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-muted">{{ __('Shipping address') }}</dt><dd class="whitespace-pre-line">{{ $customer['shipping_address'] }}</dd></div>
            @foreach (['payment_terms_note' => __('Payment terms note'), 'notes' => __('Notes'), 'void_reason' => __('Void reason')] as $attribute => $label)
                @if ($purchaseOrder->{$attribute})
                    <div class="sm:col-span-4"><dt class="text-muted">{{ $label }}</dt><dd class="whitespace-pre-line">{{ $purchaseOrder->{$attribute} }}</dd></div>
                @endif
            @endforeach
        </dl>
    </div>

    @foreach ($purchaseOrder->items as $item)
        <div class="card border border-base-300 bg-base-100">
            <div class="card-body gap-3 p-4">
                <div class="flex flex-wrap justify-between gap-3">
                    <div>
                        <h3 class="font-semibold">{{ $item->product_code }} · {{ $item->product_name }}</h3>
                        <p class="text-muted">{{ $item->notes }}</p>
                    </div>
                    <div class="text-right">
                        <p>{{ $item->quantity }} × {{ Rupiah::format($item->unit_price) }} = <strong>{{ Rupiah::format($item->line_subtotal) }}</strong></p>
                        <p class="text-muted">{{ __('Delivered: :delivered · Remaining: :remaining · Invoiced: :invoiced', ['delivered' => $item->delivered_quantity, 'remaining' => max(0, $item->quantity - $item->delivered_quantity), 'invoiced' => $item->invoiced_quantity]) }}</p>
                    </div>
                </div>
                <details class="rounded-box border border-base-300">
                    <summary class="cursor-pointer px-3 py-2">{{ __('Bill of materials per 1 unit') }} — {{ __('Material cost') }} {{ Rupiah::format($item->materialCost()) }}</summary>
                    @if ($item->materials->isEmpty())
                        <p class="px-3 pb-3 text-muted">{{ __('No materials on this line.') }}</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="table table-sm">
                                <thead><tr><th>{{ __('Material') }}</th><th class="text-right">{{ __('Quantity per unit') }}</th><th class="text-right">{{ __('Unit price') }}</th><th class="text-right">{{ __('Cost per unit') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($item->materials as $material)
                                        <tr>
                                            <td>{{ $material->material_code }} · {{ $material->material_name }}</td>
                                            <td class="text-right">{{ (float) $material->quantity_per_unit }} {{ $material->unit->label() }}</td>
                                            <td class="text-right">{{ Rupiah::format($material->unit_price) }}</td>
                                            <td class="text-right">{{ Rupiah::format($material->costPerUnit()) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </details>
            </div>
        </div>
    @endforeach

    <div class="card ml-auto w-full max-w-md border border-base-300 bg-base-100">
        <dl class="card-body gap-2">
            @foreach ([
                [__('Subtotal'), $purchaseOrder->subtotal],
                [__('Discount').($purchaseOrder->discount_type === App\Domains\Shared\Enums\DiscountType::Percentage ? $percent($purchaseOrder->discount_value) : ''), $purchaseOrder->discount_amount],
                [__('Tax base'), $purchaseOrder->tax_base],
                [__('VAT').$percent($purchaseOrder->vat_rate), $purchaseOrder->vat_amount],
                [__('Total'), $purchaseOrder->grand_total],
                [__('Income Tax Art. 23').$percent($purchaseOrder->income_tax23_rate), $purchaseOrder->income_tax23_amount],
                [__('Amount due'), $purchaseOrder->amount_due],
                [__('Material cost'), $purchaseOrder->material_cost_total],
                [__('Margin before tax'), $purchaseOrder->margin()],
            ] as [$label, $amount])
                <div class="flex justify-between gap-4"><dt>{{ $label }}</dt><dd class="font-medium whitespace-nowrap">{{ Rupiah::format($amount) }}</dd></div>
            @endforeach
        </dl>
    </div>

    @if ($purchaseOrder->revisions->isNotEmpty())
        <h2 class="text-lg font-bold">{{ __('Revision history') }}</h2>
        <x-ui.table>
            <x-slot:head><th>{{ __('Number') }}</th><th>{{ __('Replaced on') }}</th><th>{{ __('Revision reason') }}</th><th>{{ __('User') }}</th></x-slot:head>
            @foreach ($purchaseOrder->revisions as $revision)
                <tr>
                    <td><a class="link" href="{{ route('purchase-orders.revisions.show', [$purchaseOrder, $revision]) }}">{{ $revision->snapshot['header']['display_number'] }}</a></td>
                    <td class="whitespace-nowrap">{{ $revision->revised_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $revision->reason }}</td>
                    <td>{{ $revision->revisedBy?->name ?? '—' }}</td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    <h2 class="text-lg font-bold">{{ __('History') }}</h2>
    <x-ui.table :empty="$activities->isEmpty()" :empty-message="__('No history yet.')">
        <x-slot:head><th>{{ __('Date') }}</th><th>{{ __('Activity') }}</th><th>{{ __('User') }}</th></x-slot:head>
        @foreach ($activities as $activity)
            <tr>
                <td class="whitespace-nowrap">{{ $activity->created_at->format('d/m/Y H:i') }}</td>
                <td>
                    {{ match ($activity->event) {
                        'created' => __('Draft created'),
                        'updated' => __('Data updated'),
                        'revised' => __('Revised'),
                        default => PurchaseOrderStatus::tryFrom((string) $activity->event)?->label() ?? $activity->event,
                    } }}
                </td>
                <td>{{ $activity->causer?->name ?? __('System') }}</td>
            </tr>
        @endforeach
    </x-ui.table>
</x-layouts.app>
