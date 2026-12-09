@php
    use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
    use App\Domains\Shared\Support\Rupiah;

    $title = $invoice->number ?? __('Draft #:id', ['id' => $invoice->id]);
    $isDraft = $invoice->status === InvoiceDocumentStatus::Draft;
    $percent = fn (?string $rate): string => $rate === null ? '' : ' ('.rtrim(rtrim($rate, '0'), '.').'%)';
@endphp

<x-layouts.app :title="$title">
    <x-ui.page-header :title="$title" :subtitle="$customer['company_name']">
        <div class="flex flex-wrap items-center justify-end gap-2">
            <a href="{{ route('invoices.index') }}" class="btn btn-ghost btn-sm">{{ __('Back') }}</a>
            @if ($isDraft)
                @can('update', $invoice)
                    <a href="{{ route('invoices.edit', $invoice) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
                    <x-ui.confirm-modal id="issue-invoice" :action="route('invoices.issue', $invoice)" method="POST"
                        :title="__('Issue invoice?')" :message="__('It gets a number, the discount and taxes are fixed, and the delivery notes count as invoiced.')"
                        :trigger="__('Issue')" :confirm="__('Yes, issue')" trigger-class="btn btn-primary btn-sm" confirm-class="btn btn-primary" />
                @endcan
                @can('delete', $invoice)
                    <x-ui.confirm-modal id="delete-invoice" :action="route('invoices.destroy', $invoice)" :trigger="__('Delete draft')" />
                @endcan
            @endif
            @can('print', $invoice)
                <a href="{{ route('invoices.print', ['invoice' => $invoice, 'mode' => 'dot-matrix']) }}" class="btn btn-ghost btn-sm" target="_blank">{{ __('Print dot matrix') }}</a>
                <a href="{{ route('invoices.print', ['invoice' => $invoice, 'mode' => 'a4']) }}" class="btn btn-ghost btn-sm" target="_blank">{{ __('Print PDF (A4)') }}</a>
            @endcan
            {{-- Routes owned by the payment domain. --}}
            @if (in_array($invoice->status, [InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid], true))
                @can('payment.create')
                    <a href="{{ route('payments.create', $invoice) }}" class="btn btn-sm">{{ __('Record payment') }}</a>
                @endcan
            @endif
            @if ($invoice->status !== InvoiceDocumentStatus::Draft)
                @can('payment.read')
                    <a href="{{ route('payments.index', ['invoice_id' => $invoice->id]) }}" class="btn btn-ghost btn-sm">{{ __('View payments') }}</a>
                @endcan
            @endif
            @if ($invoice->isVoidable())
                @can('void', $invoice)
                    @include('quotation._reason-modal', ['id' => 'void-invoice', 'action' => route('invoices.void', $invoice), 'title' => __('Void invoice?'), 'trigger' => __('Void'), 'field' => 'void_reason', 'required' => true])
                @endcan
            @endif
        </div>
    </x-ui.page-header>

    @if ($errors->any())
        <div role="alert" class="alert alert-error alert-soft">
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if ($isDraft)
        <div role="status" class="alert alert-info alert-soft">{{ __('These amounts are an estimate; the final discount and totals are calculated when the invoice is issued.') }}</div>
    @endif

    <div class="card border border-base-300 bg-base-100">
        <dl class="card-body grid gap-4 sm:grid-cols-4">
            <div>
                <dt class="text-muted">{{ __('Status') }}</dt>
                <dd>
                    <x-ui.status-badge :status="$invoice->status" />
                    @if ($invoice->isOverdue())<x-ui.status-badge tone="error" data-overdue-badge>{{ __('Overdue') }}</x-ui.status-badge>@endif
                </dd>
            </div>
            <div><dt class="text-muted">{{ __('Document date') }}</dt><dd class="font-medium">{{ $invoice->document_date->format('d/m/Y') }}</dd></div>
            <div><dt class="text-muted">{{ __('Due date') }}</dt><dd class="font-medium">{{ $invoice->due_date?->format('d/m/Y') ?? '—' }}</dd></div>
            <div><dt class="text-muted">{{ __('Payment term (days)') }}</dt><dd>{{ $invoice->payment_term_days ?? '—' }}</dd></div>
            <div>
                <dt class="text-muted">{{ __('PO number') }}</dt>
                <dd>
                    @can('view', $invoice->purchaseOrder)
                        <a class="link" href="{{ route('purchase-orders.show', $invoice->purchaseOrder) }}">{{ $invoice->purchaseOrder->display_number }}</a>
                    @else
                        {{ $invoice->purchaseOrder->display_number }}
                    @endcan
                </dd>
            </div>
            <div><dt class="text-muted">{{ __('Paid amount') }}</dt><dd class="font-medium">{{ Rupiah::format($invoice->paid_amount) }}</dd></div>
            <div><dt class="text-muted">{{ __('Remaining amount') }}</dt><dd class="font-medium">{{ Rupiah::format(max(0, $invoice->amount_due - $invoice->paid_amount)) }}</dd></div>
            <div><dt class="text-muted">{{ __('NPWP') }}</dt><dd>{{ $customer['npwp'] ?? '—' }}</dd></div>
            <div><dt class="text-muted">{{ __('Created by') }}</dt><dd>{{ $invoice->createdBy?->name ?? '—' }}</dd></div>
            <div class="sm:col-span-4"><dt class="text-muted">{{ __('Billing address') }}</dt><dd class="whitespace-pre-line">{{ $invoice->billing_address }}</dd></div>
            @foreach (['notes' => __('Notes'), 'void_reason' => __('Void reason')] as $attribute => $label)
                @if ($invoice->{$attribute})
                    <div class="sm:col-span-4"><dt class="text-muted">{{ $label }}</dt><dd class="whitespace-pre-line">{{ $invoice->{$attribute} }}</dd></div>
                @endif
            @endforeach
        </dl>
    </div>

    <h2 class="text-lg font-bold">{{ __('Delivery Notes') }}</h2>
    <div class="flex flex-wrap gap-2">
        @foreach ($invoice->deliveryNotes as $note)
            @can('view', $note)
                <a class="badge badge-outline" href="{{ route('delivery-notes.show', $note) }}">{{ $note->number }}</a>
            @else
                <span class="badge badge-outline">{{ $note->number }}</span>
            @endcan
        @endforeach
    </div>

    <x-ui.table>
        <x-slot:head>
            <th>{{ __('Product') }}</th>
            <th class="text-right">{{ __('Quantity') }}</th>
            <th class="text-right">{{ __('Unit price') }}</th>
            <th class="text-right">{{ __('Subtotal') }}</th>
        </x-slot:head>
        @foreach ($invoice->items as $item)
            <tr>
                <td>{{ $item->product_code }} · {{ $item->product_name }}</td>
                <td class="text-right">{{ $item->quantity }}</td>
                <td class="text-right whitespace-nowrap">{{ Rupiah::format($item->unit_price) }}</td>
                <td class="text-right whitespace-nowrap">{{ Rupiah::format($item->line_total) }}</td>
            </tr>
        @endforeach
    </x-ui.table>

    <div class="card ml-auto w-full max-w-md border border-base-300 bg-base-100">
        <dl class="card-body gap-2">
            @foreach ([
                [__('Subtotal'), $invoice->subtotal],
                [__('Discount'), $invoice->discount_amount],
                [__('Tax base'), $invoice->dpp],
                [__('VAT').$percent($invoice->vat_rate), $invoice->vat_amount],
                [__('Total'), $invoice->grand_total],
                [__('Income Tax Art. 23').$percent($invoice->income_tax23_rate), $invoice->income_tax23_amount],
                [__('Amount to pay'), $invoice->amount_due],
            ] as [$label, $amount])
                <div class="flex justify-between gap-4"><dt>{{ $label }}</dt><dd class="font-medium whitespace-nowrap">{{ Rupiah::format($amount) }}</dd></div>
            @endforeach
        </dl>
    </div>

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
                        default => InvoiceDocumentStatus::tryFrom((string) $activity->event)?->label() ?? $activity->event,
                    } }}
                </td>
                <td>{{ $activity->causer?->name ?? __('System') }}</td>
            </tr>
        @endforeach
    </x-ui.table>
</x-layouts.app>
