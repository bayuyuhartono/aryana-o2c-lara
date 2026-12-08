<x-layouts.app :title="__('Customers')">
    <x-ui.page-header :title="__('Customers')">
        @can('create', App\Domains\Customer\Models\Customer::class)
            <a href="{{ route('customers.create') }}" class="btn btn-primary">{{ __('+ New customer') }}</a>
        @endcan
    </x-ui.page-header>

    <x-ui.master-filter :action="route('customers.index')" :search="$search" :status="$status" :placeholder="__('Search by code or company name')" />

    <x-ui.table :empty="$customers->isEmpty()" :empty-message="__('No customers found.')">
        <x-slot:head>
            <th>{{ __('Code') }}</th>
            <th>{{ __('Company name') }}</th>
            <th>{{ __('PIC') }}</th>
            <th>{{ __('Status') }}</th>
            <th><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        @foreach ($customers as $customer)
            <tr>
                <td class="font-mono">{{ $customer->code }}</td>
                <td class="font-medium">{{ $customer->company_name }}</td>
                <td>{{ $customer->pic_name }}</td>
                <td><x-ui.active-badge :active="$customer->is_active" /></td>
                <td>
                    <div class="flex justify-end gap-2">
                        <a href="{{ route('customers.show', $customer) }}" class="btn btn-ghost btn-sm">{{ __('Details') }}</a>
                        @can('update', $customer)
                            <a href="{{ route('customers.edit', $customer) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
                        @endcan
                        <x-ui.record-actions :record="$customer" resource="customers" :name="$customer->company_name" />
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $customers->links() }}
</x-layouts.app>
