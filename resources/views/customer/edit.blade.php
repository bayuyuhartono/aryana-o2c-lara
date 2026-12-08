<x-layouts.app :title="__('Edit :name', ['name' => $customer->company_name])">
    <x-ui.page-header :title="__('Edit :name', ['name' => $customer->company_name])" />

    <form method="POST" action="{{ route('customers.update', $customer) }}" class="card border border-base-300 bg-base-100">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('customer._form')

            <div class="card-actions justify-end">
                <a href="{{ route('customers.show', $customer) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
