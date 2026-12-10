<x-layouts.app :title="__('Invoices')">
    <x-ui.page-header :title="__('Invoices')" :subtitle="__('An invoice is made from the detail page of an issued purchase order.')" />

    <form method="GET" action="{{ route('invoices.index') }}" class="filter-bar flex flex-wrap items-end gap-2" role="search">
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
        <label class="label cursor-pointer gap-2 text-base-content">
            <input type="checkbox" name="overdue" value="1" class="checkbox checkbox-sm" @checked($filters['overdue'] === '1') />
            {{ __('Overdue only') }}
        </label>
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
            <a href="{{ route('invoices.index') }}" class="btn btn-ghost">{{ __('Reset') }}</a>
        @endif
    </form>

    <x-ui.table :empty="$invoices->isEmpty()" :empty-message="array_filter($filters) !== [] ? __('No invoices match your search.') : __('No invoices yet.')">
        <x-slot:head>
            <th>{{ __('Number') }}</th>
            <th>{{ __('Document date') }}</th>
            <th>{{ __('Customer') }}</th>
            <th>{{ __('PO number') }}</th>
            <th>{{ __('Due date') }}</th>
            <th class="text-right">{{ __('Total') }}</th>
            <th>{{ __('Status') }}</th>
        </x-slot:head>

        @foreach ($invoices as $invoice)
            <tr>
                <td class="font-medium whitespace-nowrap">
                    <a href="{{ route('invoices.show', $invoice) }}" class="link link-hover">{{ $invoice->number ?? __('Draft #:id', ['id' => $invoice->id]) }}</a>
                </td>
                <td class="whitespace-nowrap">{{ $invoice->document_date->format('d/m/Y') }}</td>
                <td>{{ $invoice->customer_snapshot['company_name'] ?? $invoice->customer->company_name }}</td>
                <td class="whitespace-nowrap">{{ $invoice->purchaseOrder->display_number ?? '—' }}</td>
                <td class="whitespace-nowrap">{{ $invoice->due_date?->format('d/m/Y') ?? '—' }}</td>
                <td class="text-right whitespace-nowrap">{{ App\Domains\Shared\Support\Rupiah::format($invoice->grand_total) }}</td>
                <td class="whitespace-nowrap">
                    <x-ui.status-badge :status="$invoice->status" />
                    @if ($invoice->isOverdue())
                        <x-ui.status-badge tone="error" data-overdue-badge>{{ __('Overdue') }}</x-ui.status-badge>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $invoices->links() }}
</x-layouts.app>
