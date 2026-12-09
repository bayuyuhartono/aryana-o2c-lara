@php
    use App\Domains\Delivery\Enums\DeliveryNoteStatus;
    use App\Domains\Delivery\Enums\InvoiceStatus;

    $title = $deliveryNote->number ?? __('Draft #:id', ['id' => $deliveryNote->id]);
    $isDraft = $deliveryNote->status === DeliveryNoteStatus::Draft;
    $isIssued = $deliveryNote->status === DeliveryNoteStatus::Issued;
@endphp

<x-layouts.app :title="$title">
    <x-ui.page-header :title="$title" :subtitle="$customer['company_name']">
        <div class="flex flex-wrap items-center justify-end gap-2">
            <a href="{{ route('delivery-notes.index') }}" class="btn btn-ghost btn-sm">{{ __('Back') }}</a>
            @if ($isDraft)
                @can('update', $deliveryNote)
                    <a href="{{ route('delivery-notes.edit', $deliveryNote) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
                    <x-ui.confirm-modal id="issue-note" :action="route('delivery-notes.issue', $deliveryNote)" method="POST"
                        :title="__('Issue delivery note?')" :message="__('It gets a number and the delivered quantity of the purchase order goes up.')"
                        :trigger="__('Issue')" :confirm="__('Yes, issue')" trigger-class="btn btn-primary btn-sm" confirm-class="btn btn-primary" />
                @endcan
                @can('delete', $deliveryNote)
                    <x-ui.confirm-modal id="delete-note" :action="route('delivery-notes.destroy', $deliveryNote)" :trigger="__('Delete draft')" />
                @endcan
            @endif
            @can('print', $deliveryNote)
                <a href="{{ route('delivery-notes.print', ['deliveryNote' => $deliveryNote, 'mode' => 'dot-matrix']) }}" class="btn btn-ghost btn-sm" target="_blank">{{ __('Print dot matrix') }}</a>
                <a href="{{ route('delivery-notes.print', ['deliveryNote' => $deliveryNote, 'mode' => 'a4']) }}" class="btn btn-ghost btn-sm" target="_blank">{{ __('Print PDF (A4)') }}</a>
            @endcan
            @if ($isIssued && $deliveryNote->invoice_status === InvoiceStatus::Uninvoiced)
                @can('void', $deliveryNote)
                    @include('quotation._reason-modal', ['id' => 'void-note', 'action' => route('delivery-notes.void', $deliveryNote), 'title' => __('Void delivery note?'), 'trigger' => __('Void'), 'field' => 'void_reason', 'required' => true])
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
            <div><dt class="text-muted">{{ __('Status') }}</dt><dd><x-ui.status-badge :status="$deliveryNote->status" /></dd></div>
            <div><dt class="text-muted">{{ __('Invoice status') }}</dt><dd><x-ui.status-badge :status="$deliveryNote->invoice_status" /></dd></div>
            <div><dt class="text-muted">{{ __('Document date') }}</dt><dd class="font-medium">{{ $deliveryNote->document_date->format('d/m/Y') }}</dd></div>
            <div>
                <dt class="text-muted">{{ __('PO number') }}</dt>
                <dd>
                    @can('view', $deliveryNote->purchaseOrder)
                        <a class="link" href="{{ route('purchase-orders.show', $deliveryNote->purchaseOrder) }}">{{ $deliveryNote->purchaseOrder->display_number }}</a>
                    @else
                        {{ $deliveryNote->purchaseOrder->display_number }}
                    @endcan
                </dd>
            </div>
            <div><dt class="text-muted">{{ __('Vehicle number') }}</dt><dd>{{ $deliveryNote->vehicle_number ?? '—' }}</dd></div>
            <div><dt class="text-muted">{{ __('Driver name') }}</dt><dd>{{ $deliveryNote->driver_name ?? '—' }}</dd></div>
            <div><dt class="text-muted">{{ __('Recipient name') }}</dt><dd>{{ $deliveryNote->recipient_name ?? '—' }}</dd></div>
            <div><dt class="text-muted">{{ __('Created by') }}</dt><dd>{{ $deliveryNote->createdBy?->name ?? '—' }}</dd></div>
            <div class="sm:col-span-4"><dt class="text-muted">{{ __('Shipping address') }}</dt><dd class="whitespace-pre-line">{{ $deliveryNote->shipping_address }}</dd></div>
            @foreach (['notes' => __('Notes'), 'void_reason' => __('Void reason')] as $attribute => $label)
                @if ($deliveryNote->{$attribute})
                    <div class="sm:col-span-4"><dt class="text-muted">{{ $label }}</dt><dd class="whitespace-pre-line">{{ $deliveryNote->{$attribute} }}</dd></div>
                @endif
            @endforeach
        </dl>
    </div>

    <x-ui.table>
        <x-slot:head>
            <th>{{ __('Product') }}</th>
            <th>{{ __('Notes') }}</th>
            <th class="text-right">{{ __('Quantity') }}</th>
        </x-slot:head>
        @foreach ($deliveryNote->items as $item)
            <tr>
                <td>{{ $item->product_code }} · {{ $item->product_name }}</td>
                <td>{{ $item->notes ?? '—' }}</td>
                <td class="text-right">{{ $item->quantity }}</td>
            </tr>
        @endforeach
    </x-ui.table>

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
                        default => DeliveryNoteStatus::tryFrom((string) $activity->event)?->label() ?? $activity->event,
                    } }}
                </td>
                <td>{{ $activity->causer?->name ?? __('System') }}</td>
            </tr>
        @endforeach
    </x-ui.table>
</x-layouts.app>
