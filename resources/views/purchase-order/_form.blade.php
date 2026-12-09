@php
    $revising ??= false;
    $submitted = old('_token') !== null;
    $rows = $submitted ? old('items', []) : $itemRows;
    $rows = array_values(array_filter(is_array($rows) ? $rows : [], 'is_array')) ?: [['quantity' => 1]];
    $lockedItems = collect($itemRows)->keyBy(fn (array $row): string => (string) $row['id'])->all();
    $scalar = fn (string $key, mixed $default): string => is_scalar($value = old($key, $default)) ? (string) $value : '';
    $checked = fn (string $key, bool $default): bool => $submitted ? (bool) old($key) : $default;
    $storedDiscount = $purchaseOrder->discount_value === null
        ? null
        : (string) Brick\Math\BigDecimal::of($purchaseOrder->discount_value)->strippedOfTrailingZeros();
@endphp

<div class="grid gap-x-6 md:grid-cols-2">
    @unless ($revising)
        <fieldset class="fieldset md:col-span-2">
            <label class="fieldset-legend" for="customer_id">{{ __('Customer') }}</label>
            <select id="customer_id" name="customer_id" required @class(['select w-full', 'select-error' => $errors->has('customer_id')])>
                <option value="">{{ __('Choose a customer') }}</option>
                @foreach ($customers as $customer)
                    <option value="{{ $customer->id }}" @selected($scalar('customer_id', $purchaseOrder->customer_id) === (string) $customer->id)>
                        {{ $customer->code }} · {{ $customer->company_name }}{{ $customer->is_active ? '' : ' ('.__('Inactive').')' }}
                    </option>
                @endforeach
            </select>
            @error('customer_id')<p class="label text-error">{{ $message }}</p>@enderror
        </fieldset>
        <x-ui.field name="document_date" :label="__('Document date')" type="date" :value="$purchaseOrder->document_date?->toDateString()" required />
    @endunless
    <x-ui.field name="customer_po_number" :label="__('Customer PO number')" :value="$purchaseOrder->customer_po_number" maxlength="100" />
    <x-ui.field name="payment_term_days" :label="__('Payment term (days)')" type="number" min="0" step="1" :value="$purchaseOrder->payment_term_days" />
    <x-ui.textarea-field name="payment_terms_note" :label="__('Payment terms note')" :value="$purchaseOrder->payment_terms_note" />
</div>

<h2 class="mt-4 text-lg font-semibold">{{ __('Items') }}</h2>
@error('items')<p class="text-sm text-error">{{ $message }}</p>@enderror

<div id="po-items" class="flex flex-col gap-3" data-next="{{ count($rows) }}">
    @foreach ($rows as $index => $row)
        @include('purchase-order._item')
    @endforeach
</div>

<div><button type="button" class="btn btn-sm" id="po-item-add">{{ __('+ Add item') }}</button></div>

<template id="po-item-template">
    @include('purchase-order._item', ['index' => '__INDEX__', 'row' => ['quantity' => 1]])
</template>
<template id="po-material-template">
    <table><tbody>@include('purchase-order._material-row', ['index' => '__INDEX__', 'line' => '__LINE__', 'material' => []])</tbody></table>
</template>

<h2 class="mt-4 text-lg font-semibold">{{ __('Discount and tax') }}</h2>

<div class="flex flex-col gap-3">
    <div class="flex flex-wrap items-start gap-3">
        <label class="label cursor-pointer gap-2 text-base-content">
            <input type="checkbox" name="apply_discount" value="1" class="checkbox" @checked($checked('apply_discount', $purchaseOrder->discount_type !== null)) />
            {{ __('Discount') }}
        </label>
        <select name="discount_type" class="select w-auto" aria-label="{{ __('Discount type') }}">
            @foreach ($discountTypes as $type)
                <option value="{{ $type->value }}" @selected($scalar('discount_type', $purchaseOrder->discount_type?->value) === $type->value)>{{ $type->label() }}</option>
            @endforeach
        </select>
        <div>
            <input type="number" min="0" step="0.01" name="discount_value" value="{{ $scalar('discount_value', $storedDiscount) }}" aria-label="{{ __('Discount value') }}" @class(['input w-48', 'input-error' => $errors->has('discount_value')]) />
            @error('discount_value')<p class="label text-error">{{ $message }}</p>@enderror
        </div>
    </div>

    @foreach (['apply_vat' => __('VAT'), 'apply_income_tax23' => __('Income Tax Art. 23')] as $name => $label)
        <div>
            <label class="label cursor-pointer gap-2 text-base-content">
                <input type="checkbox" name="{{ $name }}" value="1" class="checkbox" @checked($checked($name, (bool) $purchaseOrder->{$name})) />
                {{ $label }}
            </label>
            @error($name)<p class="label text-error">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>

<x-ui.textarea-field name="notes" :label="__('Notes')" :value="$purchaseOrder->notes" />

<script>
    (() => {
        const items = document.getElementById('po-items');
        const itemTemplate = document.getElementById('po-item-template').innerHTML;
        const materialTemplate = document.getElementById('po-material-template').content.querySelector('tbody').innerHTML;
        const boms = @json($templates);
        let nextItem = Number(items.dataset.next);

        const addMaterial = (item, values = {}) => {
            const body = item.querySelector('[data-materials]');
            const line = Number(body.dataset.next);
            body.dataset.next = line + 1;
            body.insertAdjacentHTML('beforeend', materialTemplate.replaceAll('__INDEX__', item.dataset.index).replaceAll('__LINE__', line));
            const row = body.lastElementChild;
            row.querySelector('[data-material]').value = values.material_id ?? '';
            row.querySelector('[name$="[quantity_per_unit]"]').value = values.quantity_per_unit ?? '';
            row.querySelector('[data-material-price]').value = values.unit_price ?? '';
        };

        const loadTemplate = (item, productId) => {
            item.querySelector('[data-materials]').replaceChildren();
            (boms[productId] ?? []).forEach((values) => addMaterial(item, values));
            item.querySelector('[data-reload-flag]').value = '1';
        };

        document.getElementById('po-item-add').addEventListener('click', () => {
            items.insertAdjacentHTML('beforeend', itemTemplate.replaceAll('__INDEX__', nextItem++));
        });

        items.addEventListener('click', (event) => {
            const item = event.target.closest('[data-item]');

            if (event.target.closest('[data-item-remove]')) {
                item.remove();
            } else if (event.target.closest('[data-bom-reload]')) {
                loadTemplate(item, item.querySelector('[data-product]').value);
            } else if (event.target.closest('[data-material-add]')) {
                addMaterial(item);
            } else if (event.target.closest('[data-material-remove]')) {
                event.target.closest('[data-material-row]').remove();
            }
        });

        items.addEventListener('change', (event) => {
            const item = event.target.closest('[data-item]');

            if (event.target.matches('[data-product]')) {
                item.querySelector('[data-price-input]').value = event.target.selectedOptions[0].dataset.price ?? '';
                loadTemplate(item, event.target.value);
            } else if (event.target.matches('[data-material]')) {
                event.target.closest('tr').querySelector('[data-material-price]').value = event.target.selectedOptions[0].dataset.price ?? '';
            }
        });
    })();
</script>
