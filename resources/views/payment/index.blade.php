<x-layouts.app :title="__('Payments')">
    <x-ui.page-header :title="__('Payments')" :subtitle="__('A payment is recorded from the detail page of an issued invoice.')">
        <a href="{{ route('payments.index', ['status' => 'pending']) }}" class="btn btn-sm btn-warning btn-soft">
            {{ __('Awaiting verification') }} <span class="badge badge-sm">{{ $awaitingCount }}</span>
        </a>
    </x-ui.page-header>

    <form method="GET" action="{{ route('payments.index') }}" class="filter-bar flex flex-wrap items-end gap-2" role="search">
        @if ($filters['invoice_id'] !== '')
            <input type="hidden" name="invoice_id" value="{{ $filters['invoice_id'] }}" />
        @endif
        <input type="search" name="receipt_number" value="{{ $filters['receipt_number'] }}" placeholder="{{ __('Receipt number') }}" aria-label="{{ __('Receipt number') }}" class="input w-48" />
        <input type="search" name="invoice_number" value="{{ $filters['invoice_number'] }}" placeholder="{{ __('Invoice number') }}" aria-label="{{ __('Invoice number') }}" class="input w-48" />
        <select name="status" class="select w-auto" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All') }}</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <select name="method" class="select w-auto" aria-label="{{ __('Payment method') }}">
            <option value="">{{ __('All methods') }}</option>
            @foreach ($methods as $method)
                <option value="{{ $method->value }}" @selected($filters['method'] === $method->value)>{{ $method->label() }}</option>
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
            <a href="{{ route('payments.index') }}" class="btn btn-ghost">{{ __('Reset') }}</a>
        @endif
    </form>

    <x-ui.table :empty="$payments->isEmpty()" :empty-message="array_filter($filters) !== [] ? __('No payments match your search.') : __('No payments yet.')">
        <x-slot:head>
            <th>{{ __('Payment date') }}</th>
            <th>{{ __('Receipt number') }}</th>
            <th>{{ __('Invoice number') }}</th>
            <th>{{ __('Customer') }}</th>
            <th>{{ __('Payment method') }}</th>
            <th class="text-right">{{ __('Amount') }}</th>
            <th>{{ __('Status') }}</th>
        </x-slot:head>

        @foreach ($payments as $payment)
            <tr>
                <td class="whitespace-nowrap">
                    <a href="{{ route('payments.show', $payment) }}" class="link link-hover">{{ $payment->payment_date->format('d/m/Y') }}</a>
                </td>
                <td class="whitespace-nowrap">{{ $payment->receipt_number ?? '—' }}</td>
                <td class="whitespace-nowrap">{{ $payment->invoice->number ?? '—' }}</td>
                <td>{{ $payment->customer->company_name }}</td>
                <td>{{ $payment->method->label() }}</td>
                <td class="text-right whitespace-nowrap">{{ App\Domains\Shared\Support\Rupiah::format($payment->amount) }}</td>
                <td><x-ui.status-badge :status="$payment->status" /></td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $payments->links() }}
</x-layouts.app>
