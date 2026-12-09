@php
    $value = fn (string $name): string => is_scalar($row[$name] ?? '') ? (string) ($row[$name] ?? '') : '';
    $bom = array_values(array_filter(is_array($row['materials'] ?? null) ? $row['materials'] : [], 'is_array'));
    $locked = $lockedItems[$value('id')] ?? ['delivered_quantity' => 0, 'invoiced_quantity' => 0];
    $isNew = $value('id') === '';
    $sync = $submitted ? (bool) ($row['sync_bom_to_master'] ?? false) : (bool) ($row['sync_bom_to_master'] ?? $isNew);
    $hasError = collect($errors->keys())->contains(fn (string $key): bool => str_starts_with($key, "items.$index."));
@endphp

<div class="card border border-base-300 bg-base-100" data-item data-index="{{ $index }}">
    <div class="card-body gap-3 p-4">
        <input type="hidden" name="items[{{ $index }}][id]" value="{{ $value('id') }}" />
        <input type="hidden" name="items[{{ $index }}][has_bom]" value="1" />
        <input type="hidden" name="items[{{ $index }}][reload_bom]" value="{{ $value('reload_bom') === '1' ? '1' : '0' }}" data-reload-flag />

        <div class="flex flex-wrap items-start gap-3">
            <div class="grow">
                <select name="items[{{ $index }}][product_id]" aria-label="{{ __('Product') }}" data-product @class(['select w-full', 'select-error' => $errors->has("items.$index.product_id")])>
                    <option value="">{{ __('Choose a product') }}</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" data-price="{{ $product->standard_price }}" @selected($value('product_id') === (string) $product->id)>
                            {{ $product->code }} · {{ $product->name }}{{ $product->is_active ? '' : ' ('.__('Inactive').')' }}
                        </option>
                    @endforeach
                </select>
                @error("items.$index.product_id")<p class="label text-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <input type="number" min="{{ max(1, $locked['delivered_quantity']) }}" step="1" name="items[{{ $index }}][quantity]" value="{{ $value('quantity') }}" aria-label="{{ __('Quantity') }}" @class(['input w-24', 'input-error' => $errors->has("items.$index.quantity")]) />
                @error("items.$index.quantity")<p class="label text-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <input type="number" min="0" step="1" name="items[{{ $index }}][unit_price]" value="{{ $value('unit_price') }}" aria-label="{{ __('Unit price') }}" data-price-input @readonly($locked['invoiced_quantity'] > 0) @class(['input w-40', 'input-error' => $errors->has("items.$index.unit_price")]) />
                @error("items.$index.unit_price")<p class="label text-error">{{ $message }}</p>@enderror
            </div>
            <input type="text" maxlength="255" name="items[{{ $index }}][notes]" value="{{ $value('notes') }}" aria-label="{{ __('Notes') }}" placeholder="{{ __('Notes') }}" class="input grow" />
            @if ($locked['delivered_quantity'] === 0 && $locked['invoiced_quantity'] === 0)
                <button type="button" class="btn btn-ghost" data-item-remove>{{ __('Delete') }}</button>
            @endif
        </div>

        <details class="rounded-box border border-base-300" @if ($hasError) open @endif>
            <summary class="cursor-pointer px-3 py-2 font-medium">{{ __('Bill of materials per 1 unit') }}</summary>
            <div class="overflow-x-auto px-3 pb-3">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>{{ __('Material') }}</th>
                            <th>{{ __('Quantity per unit') }}</th>
                            <th>{{ __('Unit price') }}</th>
                            <th>{{ __('Notes') }}</th>
                            <th><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody data-materials data-next="{{ count($bom) }}">
                        @foreach ($bom as $line => $material)
                            @include('purchase-order._material-row')
                        @endforeach
                    </tbody>
                </table>
                <button type="button" class="btn btn-sm" data-material-add>{{ __('+ Add material') }}</button>
                <button type="button" class="btn btn-ghost btn-sm" data-bom-reload>{{ __('Reload BOM from template') }}</button>
            </div>
        </details>

        @if ($canSync)
            <label class="label cursor-pointer justify-start gap-2 whitespace-normal text-base-content">
                <input type="checkbox" name="items[{{ $index }}][sync_bom_to_master]" value="1" class="checkbox checkbox-sm" @checked($sync) />
                {{ __('Save material and price changes to master data') }}
            </label>
            @error("items.$index.sync_bom_to_master")<p class="label text-error">{{ $message }}</p>@enderror
        @endif
    </div>
</div>
