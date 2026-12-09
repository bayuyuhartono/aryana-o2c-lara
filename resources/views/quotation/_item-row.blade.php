@php
    $field = fn (string $name): string => is_scalar($row[$name] ?? '') ? (string) ($row[$name] ?? '') : '';
@endphp

<tr class="align-top">
    <td>
        <select name="items[{{ $index }}][product_id]" aria-label="{{ __('Product') }}" data-item-product
            @class(['select w-full min-w-56', 'select-error' => $errors->has("items.$index.product_id")])>
            <option value="">{{ __('Choose a product') }}</option>
            @foreach ($products as $product)
                <option value="{{ $product->id }}" data-price="{{ $product->standard_price }}" @selected($field('product_id') === (string) $product->id)>
                    {{ $product->code }} · {{ $product->name }}{{ $product->is_active ? '' : ' ('.__('Inactive').')' }}
                </option>
            @endforeach
        </select>
        @error("items.$index.product_id")<p class="label text-error">{{ $message }}</p>@enderror
    </td>
    <td>
        <input type="number" min="1" step="1" name="items[{{ $index }}][quantity]" value="{{ $field('quantity') }}" aria-label="{{ __('Quantity') }}"
            @class(['input w-24', 'input-error' => $errors->has("items.$index.quantity")]) />
        @error("items.$index.quantity")<p class="label text-error">{{ $message }}</p>@enderror
    </td>
    <td>
        <input type="number" min="0" step="1" name="items[{{ $index }}][unit_price]" value="{{ $field('unit_price') }}" aria-label="{{ __('Unit price') }}" data-item-price
            @class(['input w-40', 'input-error' => $errors->has("items.$index.unit_price")]) />
        @error("items.$index.unit_price")<p class="label text-error">{{ $message }}</p>@enderror
    </td>
    <td>
        <input type="text" maxlength="255" name="items[{{ $index }}][notes]" value="{{ $field('notes') }}" aria-label="{{ __('Notes') }}"
            @class(['input w-full min-w-40', 'input-error' => $errors->has("items.$index.notes")]) />
        @error("items.$index.notes")<p class="label text-error">{{ $message }}</p>@enderror
    </td>
    <td><button type="button" class="btn btn-ghost btn-sm" data-item-remove>{{ __('Delete') }}</button></td>
</tr>
