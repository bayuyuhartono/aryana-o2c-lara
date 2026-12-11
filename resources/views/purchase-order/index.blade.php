<x-layouts.app :title="__('Purchase Orders')">
    <x-ui.page-header :title="__('Purchase Orders')">
        @can('create', App\Domains\PurchaseOrder\Models\PurchaseOrder::class)
            <a href="{{ route('purchase-orders.create') }}" class="btn btn-primary">{{ __('+ New purchase order') }}</a>
        @endcan
    </x-ui.page-header>

    <form method="GET" action="{{ route('purchase-orders.index') }}" class="filter-bar flex flex-wrap items-end gap-2" role="search">
        <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('Search by number') }}" aria-label="{{ __('Search by number') }}" class="input w-52" />
        <select name="status" class="select w-auto" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All') }}</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <select name="delivery_status" class="select w-auto" aria-label="{{ __('Delivery status') }}">
            <option value="">{{ __('All delivery statuses') }}</option>
            @foreach ($deliveryStatuses as $status)
                <option value="{{ $status->value }}" @selected($filters['delivery_status'] === $status->value)>{{ $status->label() }}</option>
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
            <a href="{{ route('purchase-orders.index') }}" class="btn btn-ghost">{{ __('Reset') }}</a>
        @endif
    </form>

    <x-ui.table :empty="$purchaseOrders->isEmpty()" :empty-message="array_filter($filters) !== [] ? __('No purchase orders match your search.') : __('No purchase orders yet.')">
        <x-slot:head>
            <th>{{ __('Number') }}</th>
            <th>{{ __('Document date') }}</th>
            <th>{{ __('Customer') }}</th>
            <th class="text-right">{{ __('Total') }}</th>
            <th>{{ __('Delivery status') }}</th>
            <th>{{ __('Status') }}</th>
        </x-slot:head>

        @foreach ($purchaseOrders as $order)
            <tr>
                <td class="font-medium whitespace-nowrap">
                    <a href="{{ route('purchase-orders.show', $order) }}" class="link link-hover">{{ $order->display_number ?? __('Draft #:id', ['id' => $order->id]) }}</a>
                </td>
                <td class="whitespace-nowrap">{{ $order->document_date->format('d/m/Y') }}</td>
                <td>{{ $order->customer_snapshot['company_name'] ?? $order->customer->company_name }}</td>
                <td class="text-right whitespace-nowrap">{{ App\Domains\Shared\Support\Rupiah::format($order->grand_total) }}</td>
                <td><x-ui.status-badge :status="$order->delivery_status" /></td>
                <td><x-ui.status-badge :status="$order->status" /></td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $purchaseOrders->links() }}
</x-layouts.app>
