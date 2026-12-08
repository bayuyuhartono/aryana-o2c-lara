<x-layouts.app :title="$customer->company_name">
    <x-ui.page-header :title="$customer->company_name" :subtitle="$customer->code">
        <a href="{{ route('customers.index') }}" class="btn btn-ghost btn-sm">{{ __('Back') }}</a>
        @can('update', $customer)
            <a href="{{ route('customers.edit', $customer) }}" class="btn btn-sm">{{ __('Edit') }}</a>
        @endcan
        <x-ui.record-actions :record="$customer" resource="customers" :name="$customer->company_name" />
    </x-ui.page-header>

    <div class="card border border-base-300 bg-base-100">
        <dl class="card-body grid gap-4 md:grid-cols-2">
            <div><dt class="text-sm text-muted">{{ __('Status') }}</dt><dd><x-ui.active-badge :active="$customer->is_active" /></dd></div>
            <div><dt class="text-sm text-muted">{{ __('NPWP') }}</dt><dd>{{ $customer->formatted_npwp ?? '—' }}</dd></div>
            <div><dt class="text-sm text-muted">{{ __('PIC name') }}</dt><dd>{{ $customer->pic_name }}</dd></div>
            <div><dt class="text-sm text-muted">{{ __('PIC phone') }}</dt><dd>{{ $customer->pic_phone ?? '—' }}</dd></div>
            <div><dt class="text-sm text-muted">{{ __('PIC email') }}</dt><dd>{{ $customer->pic_email ?? '—' }}</dd></div>
            <div></div>
            <div><dt class="text-sm text-muted">{{ __('Shipping address') }}</dt><dd class="whitespace-pre-line">{{ $customer->shipping_address }}</dd></div>
            <div><dt class="text-sm text-muted">{{ __('Billing address') }}</dt><dd class="whitespace-pre-line">{{ $customer->billing_address }}</dd></div>
        </dl>
    </div>
</x-layouts.app>
