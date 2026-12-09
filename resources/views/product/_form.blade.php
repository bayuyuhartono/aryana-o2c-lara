@php
    $product ??= null;
    $rows = array_values(old('_token') !== null ? old('items', []) : $bomRows);
    $hasInactiveMaterial = $materials->where('is_active', false)->whereIn('id', array_column($rows, 'material_id'))->isNotEmpty();
@endphp

<div class="grid gap-x-6 md:grid-cols-2">
    <x-ui.field name="code" :label="__('Code')" :value="$product?->code" required maxlength="30" />
    <x-ui.field name="name" :label="__('Product name')" :value="$product?->name" required />
    <x-ui.field name="standard_price" :label="__('Standard selling price')" type="number" min="0" step="1" :value="$product?->standard_price" required />
    <x-ui.textarea-field name="specification" :label="__('Specification')" :value="$product?->specification" />
</div>

<h2 class="mt-4 text-lg font-semibold">{{ __('Bill of materials per 1 unit') }}</h2>

@if ($hasInactiveMaterial)
    <x-product.inactive-material-warning />
@endif

@error('items')
    <p class="text-sm text-error">{{ $message }}</p>
@enderror

<div class="overflow-x-auto">
    <table class="table table-sm">
        <thead>
            <tr>
                <th>{{ __('Material') }}</th>
                <th>{{ __('Quantity per unit') }}</th>
                <th>{{ __('Notes') }}</th>
                <th><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr>
        </thead>
        <tbody id="bom-rows">
            @foreach ($rows as $index => $row)
                @include('product._bom-row', ['index' => $index, 'row' => $row])
            @endforeach
        </tbody>
    </table>
</div>

<div>
    <button type="button" class="btn btn-sm" id="bom-add">{{ __('+ Add material') }}</button>
</div>

<template id="bom-row-template">
    @include('product._bom-row', ['index' => '__INDEX__', 'row' => []])
</template>

<script>
    (() => {
        const rows = document.getElementById('bom-rows');
        const template = document.getElementById('bom-row-template').innerHTML;
        let nextIndex = rows.children.length;

        document.getElementById('bom-add').addEventListener('click', () => {
            rows.insertAdjacentHTML('beforeend', template.replaceAll('__INDEX__', nextIndex++));
        });

        rows.addEventListener('click', (event) => {
            if (event.target.closest('[data-bom-remove]')) {
                event.target.closest('tr').remove();
            }
        });
    })();
</script>
