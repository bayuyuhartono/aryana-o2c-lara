<x-layouts.app :title="__('Quotations')">
    <x-ui.page-header :title="__('Quotations')">
        @can('create', App\Domains\Quotation\Models\Quotation::class)
            <a href="{{ route('quotations.create') }}" class="btn btn-primary">{{ __('+ New quotation') }}</a>
        @endcan
    </x-ui.page-header>

    <form method="GET" action="{{ route('quotations.index') }}" class="filter-bar flex flex-wrap items-end gap-2" role="search">
        <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('Search by number') }}" aria-label="{{ __('Search by number') }}" class="input w-52" />
        <select name="status" class="select w-auto" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All') }}</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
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
            <a href="{{ route('quotations.index') }}" class="btn btn-ghost">{{ __('Reset') }}</a>
        @endif
    </form>

    <x-ui.table :empty="$quotations->isEmpty()" :empty-message="array_filter($filters) !== [] ? __('No quotations match your search.') : __('No quotations yet.')">
        <x-slot:head>
            <th>{{ __('Number') }}</th>
            <th>{{ __('Document date') }}</th>
            <th>{{ __('Customer') }}</th>
            <th>{{ __('Valid until') }}</th>
            <th class="text-right">{{ __('Total') }}</th>
            <th>{{ __('Status') }}</th>
        </x-slot:head>

        @foreach ($quotations as $quotation)
            <tr>
                <td class="font-medium whitespace-nowrap">
                    <a href="{{ route('quotations.show', $quotation) }}" class="link link-hover">{{ $quotation->number ?? __('Draft #:id', ['id' => $quotation->id]) }}</a>
                </td>
                <td class="whitespace-nowrap">{{ $quotation->document_date->format('d/m/Y') }}</td>
                <td>{{ $quotation->customer_snapshot['company_name'] ?? $quotation->customer->company_name }}</td>
                <td class="whitespace-nowrap">{{ $quotation->valid_until->format('d/m/Y') }}</td>
                <td class="text-right whitespace-nowrap">{{ App\Domains\Shared\Support\Rupiah::format($quotation->grand_total) }}</td>
                <td><x-ui.status-badge :status="$quotation->status" /></td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $quotations->links() }}
</x-layouts.app>
