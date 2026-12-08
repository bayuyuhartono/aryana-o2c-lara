<x-layouts.app :title="__('Products')">
    <x-ui.page-header :title="__('Products')">
        @can('create', App\Domains\Product\Models\Product::class)
            <a href="{{ route('products.create') }}" class="btn btn-primary">{{ __('+ New product') }}</a>
        @endcan
    </x-ui.page-header>

    <x-ui.master-filter :action="route('products.index')" :search="$search" :status="$status" :placeholder="__('Search by code or product name')" />

    <x-ui.table :empty="$products->isEmpty()" :empty-message="__('No products found.')">
        <x-slot:head>
            <th>{{ __('Code') }}</th>
            <th>{{ __('Product name') }}</th>
            <th class="text-right">{{ __('Standard selling price') }}</th>
            <th class="text-right">{{ __('BOM materials') }}</th>
            <th>{{ __('Status') }}</th>
            <th><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        @foreach ($products as $product)
            <tr>
                <td class="font-mono">{{ $product->code }}</td>
                <td class="font-medium">{{ $product->name }}</td>
                <td class="text-right tabular-nums">{{ App\Domains\Shared\Support\Rupiah::format($product->standard_price) }}</td>
                <td class="text-right tabular-nums">{{ $product->bom_items_count }}</td>
                <td><x-ui.active-badge :active="$product->is_active" /></td>
                <td>
                    <div class="flex justify-end gap-2">
                        <a href="{{ route('products.show', $product) }}" class="btn btn-ghost btn-sm">{{ __('Details') }}</a>
                        @can('update', $product)
                            <a href="{{ route('products.edit', $product) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
                        @endcan
                        <x-ui.record-actions :record="$product" resource="products" :name="$product->name" />
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $products->links() }}
</x-layouts.app>
