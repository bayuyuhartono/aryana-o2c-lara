@php
    $submitted = old('_token') !== null;
    $oldItems = $submitted && is_array(old('items')) ? collect(old('items'))->filter('is_array')->keyBy(fn (array $row) => (string) ($row['purchase_order_item_id'] ?? '')) : null;
    $scalar = fn (string $key, mixed $default): string => is_scalar($value = old($key, $default)) ? (string) $value : '';
@endphp

@error('purchase_order')<div role="alert" class="alert alert-error alert-soft">{{ $message }}</div>@enderror

<div class="grid gap-x-6 md:grid-cols-2">
    <x-ui.field name="document_date" :label="__('Document date')" type="date" :value="$deliveryNote->document_date?->toDateString()" required />
    <x-ui.field name="vehicle_number" :label="__('Vehicle number')" :value="$deliveryNote->vehicle_number" maxlength="50" />
    <x-ui.field name="driver_name" :label="__('Driver name')" :value="$deliveryNote->driver_name" maxlength="100" />
    <x-ui.field name="recipient_name" :label="__('Recipient name')" :value="$deliveryNote->recipient_name" maxlength="100" />
    <div class="md:col-span-2"><x-ui.textarea-field name="shipping_address" :label="__('Shipping address')" :value="$deliveryNote->shipping_address" required /></div>
</div>

<h2 class="mt-4 text-lg font-semibold">{{ __('Items') }}</h2>
@error('items')<p class="text-sm text-error">{{ $message }}</p>@enderror

<div class="overflow-x-auto">
    <table class="table table-sm">
        <thead>
            <tr>
                <th>{{ __('Product') }}</th>
                <th class="text-right">{{ __('Ordered') }}</th>
                <th class="text-right">{{ __('Delivered') }}</th>
                <th class="text-right">{{ __('Remaining') }}</th>
                <th>{{ __('Quantity to deliver') }}</th>
                <th>{{ __('Notes') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $index => $row)
                @php
                    $old = $oldItems?->get((string) $row['purchase_order_item_id']);
                    $quantity = $old !== null && is_scalar($old['quantity'] ?? null) ? (string) $old['quantity'] : (string) $row['quantity'];
                    $notes = $old !== null && is_scalar($old['notes'] ?? null) ? (string) $old['notes'] : (string) $row['notes'];
                @endphp
                <tr class="align-top">
                    <td>
                        <input type="hidden" name="items[{{ $index }}][purchase_order_item_id]" value="{{ $row['purchase_order_item_id'] }}" />
                        {{ $row['product'] }}
                    </td>
                    <td class="text-right">{{ $row['ordered'] }}</td>
                    <td class="text-right">{{ $row['delivered'] }}</td>
                    <td class="text-right">{{ $row['remaining'] }}</td>
                    <td>
                        <input type="number" min="0" max="{{ $row['remaining'] }}" step="1" name="items[{{ $index }}][quantity]" value="{{ $quantity }}" aria-label="{{ __('Quantity to deliver') }}"
                            @class(['input input-sm w-28', 'input-error' => $errors->has("items.$index.quantity")]) />
                        @error("items.$index.quantity")<p class="label text-error">{{ $message }}</p>@enderror
                    </td>
                    <td><input type="text" maxlength="255" name="items[{{ $index }}][notes]" value="{{ $notes }}" aria-label="{{ __('Notes') }}" class="input input-sm w-full min-w-40" /></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<x-ui.textarea-field name="notes" :label="__('Notes')" :value="$deliveryNote->notes" />
