@php
    $submitted = old('_token') !== null;
    $rows = $submitted ? old('items', []) : $itemRows;
    $rows = array_values(array_filter(is_array($rows) ? $rows : [], 'is_array')) ?: [['quantity' => 1]];
    $scalar = fn (string $key, mixed $default): string => is_scalar($value = old($key, $default)) ? (string) $value : '';
    $storedDiscount = $quotation->discount_value === null
        ? null
        : (string) Brick\Math\BigDecimal::of($quotation->discount_value)->strippedOfTrailingZeros();
    $checked = fn (string $key, bool $default): bool => $submitted ? (bool) old($key) : $default;
@endphp

<div class="grid gap-x-6 md:grid-cols-2">
    <fieldset class="fieldset md:col-span-2">
        <label class="fieldset-legend" for="customer_id">{{ __('Customer') }}</label>
        <select id="customer_id" name="customer_id" required @class(['select w-full', 'select-error' => $errors->has('customer_id')])>
            <option value="">{{ __('Choose a customer') }}</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->id }}" @selected($scalar('customer_id', $quotation->customer_id) === (string) $customer->id)>
                    {{ $customer->code }} · {{ $customer->company_name }}{{ $customer->is_active ? '' : ' ('.__('Inactive').')' }}
                </option>
            @endforeach
        </select>
        @error('customer_id')<p class="label text-error">{{ $message }}</p>@enderror
    </fieldset>

    <x-ui.field name="document_date" :label="__('Document date')" type="date" :value="$quotation->document_date?->toDateString()" required />
    <x-ui.field name="valid_until" :label="__('Valid until')" type="date" :value="$quotation->valid_until?->toDateString()" required />
    <x-ui.field name="payment_term_days" :label="__('Payment term (days)')" type="number" min="0" step="1" :value="$quotation->payment_term_days" />
    <x-ui.textarea-field name="payment_terms_note" :label="__('Payment terms note')" :value="$quotation->payment_terms_note" />
</div>

<h2 class="mt-4 text-lg font-semibold">{{ __('Items') }}</h2>
@error('items')<p class="text-sm text-error">{{ $message }}</p>@enderror

<div class="overflow-x-auto">
    <table class="table table-sm">
        <thead>
            <tr>
                <th>{{ __('Product') }}</th>
                <th>{{ __('Quantity') }}</th>
                <th>{{ __('Unit price') }}</th>
                <th>{{ __('Notes') }}</th>
                <th><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr>
        </thead>
        <tbody id="item-rows">
            @foreach ($rows as $index => $row)
                @include('quotation._item-row', ['index' => $index, 'row' => $row])
            @endforeach
        </tbody>
    </table>
</div>

<div><button type="button" class="btn btn-sm" id="item-add">{{ __('+ Add item') }}</button></div>

<template id="item-row-template">
    @include('quotation._item-row', ['index' => '__INDEX__', 'row' => ['quantity' => 1]])
</template>

<h2 class="mt-4 text-lg font-semibold">{{ __('Discount and tax') }}</h2>

<div class="flex flex-col gap-3">
    <div class="flex flex-wrap items-start gap-3">
        <label class="label cursor-pointer gap-2 text-base-content">
            <input type="checkbox" name="apply_discount" value="1" class="checkbox" @checked($checked('apply_discount', $quotation->discount_type !== null)) />
            {{ __('Discount') }}
        </label>
        <select name="discount_type" class="select w-auto" aria-label="{{ __('Discount type') }}">
            @foreach ($discountTypes as $type)
                <option value="{{ $type->value }}" @selected($scalar('discount_type', $quotation->discount_type?->value) === $type->value)>{{ $type->label() }}</option>
            @endforeach
        </select>
        <div>
            <input type="number" min="0" step="0.01" name="discount_value" value="{{ $scalar('discount_value', $storedDiscount) }}"
                aria-label="{{ __('Discount value') }}" @class(['input w-48', 'input-error' => $errors->has('discount_value')]) />
            @error('discount_value')<p class="label text-error">{{ $message }}</p>@enderror
        </div>
    </div>

    @foreach (['apply_vat' => __('VAT'), 'apply_income_tax23' => __('Income Tax Art. 23')] as $name => $label)
        <div>
            <label class="label cursor-pointer gap-2 text-base-content">
                <input type="checkbox" name="{{ $name }}" value="1" class="checkbox" @checked($checked($name, (bool) $quotation->{$name})) />
                {{ $label }}
            </label>
            @error($name)<p class="label text-error">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>

<x-ui.textarea-field name="notes" :label="__('Notes')" :value="$quotation->notes" />

<script>
    (() => {
        const rows = document.getElementById('item-rows');
        const template = document.getElementById('item-row-template').innerHTML;
        let nextIndex = rows.children.length;

        document.getElementById('item-add').addEventListener('click', () => {
            rows.insertAdjacentHTML('beforeend', template.replaceAll('__INDEX__', nextIndex++));
        });

        rows.addEventListener('click', (event) => {
            if (event.target.closest('[data-item-remove]')) {
                event.target.closest('tr').remove();
            }
        });

        rows.addEventListener('change', (event) => {
            if (event.target.matches('[data-item-product]')) {
                event.target.closest('tr').querySelector('[data-item-price]').value = event.target.selectedOptions[0].dataset.price ?? '';
            }
        });
    })();
</script>
