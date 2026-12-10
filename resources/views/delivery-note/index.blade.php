<x-layouts.app :title="__('Delivery Notes')">
    <x-ui.page-header :title="__('Delivery Notes')" :subtitle="__('A delivery note is made from the detail page of an issued purchase order.')" />

    <form method="GET" action="{{ route('delivery-notes.index') }}" class="filter-bar flex flex-wrap items-end gap-2" role="search">
        @if ($filters['purchase_order_id'] !== '')
            <input type="hidden" name="purchase_order_id" value="{{ $filters['purchase_order_id'] }}" />
        @endif
        <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('Search by number') }}" aria-label="{{ __('Search by number') }}" class="input w-48" />
        <input type="search" name="po_number" value="{{ $filters['po_number'] }}" placeholder="{{ __('PO number') }}" aria-label="{{ __('PO number') }}" class="input w-48" />
        <select name="status" class="select w-auto" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All') }}</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <select name="invoice_status" class="select w-auto" aria-label="{{ __('Invoice status') }}">
            <option value="">{{ __('All invoice statuses') }}</option>
            @foreach ($invoiceStatuses as $status)
                <option value="{{ $status->value }}" @selected($filters['invoice_status'] === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <select name="customer_id" class="select w-auto" aria-label="{{ __('Customer') }}">
            <option value="">{{ __('All customers') }}</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->id }}" @selected($filters['customer_id'] === (string) $customer->id)>{{ $customer->company_name }}</option>
            @endforeach
        </select>
        <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="input w-auto" aria-label="{{ __('From date') }}" />
        <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="input w-auto" aria-label="{{ __('To date') }}" />
        <button type="submit" class="btn btn-primary">{{ __('Search') }}</button>
        @if (array_filter($filters) !== [])
            <a href="{{ route('delivery-notes.index') }}" class="btn btn-ghost">{{ __('Reset') }}</a>
        @endif
    </form>

    <x-ui.table :empty="$deliveryNotes->isEmpty()" :empty-message="array_filter($filters) !== [] ? __('No delivery notes match your search.') : __('No delivery notes yet.')">
        <x-slot:head>
            <th>{{ __('Number') }}</th>
            <th>{{ __('Document date') }}</th>
            <th>{{ __('Customer') }}</th>
            <th>{{ __('PO number') }}</th>
            <th>{{ __('Invoice status') }}</th>
            <th>{{ __('Status') }}</th>
        </x-slot:head>

        @foreach ($deliveryNotes as $note)
            <tr>
                <td class="font-medium whitespace-nowrap">
                    <a href="{{ route('delivery-notes.show', $note) }}" class="link link-hover">{{ $note->number ?? __('Draft #:id', ['id' => $note->id]) }}</a>
                </td>
                <td class="whitespace-nowrap">{{ $note->document_date->format('d/m/Y') }}</td>
                <td>{{ $note->customer_snapshot['company_name'] ?? $note->customer->company_name }}</td>
                <td class="whitespace-nowrap">{{ $note->purchaseOrder->display_number ?? '—' }}</td>
                <td><x-ui.status-badge :status="$note->invoice_status" /></td>
                <td><x-ui.status-badge :status="$note->status" /></td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $deliveryNotes->links() }}
</x-layouts.app>
