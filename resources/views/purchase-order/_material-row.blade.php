@php
    $value = fn (string $name): string => is_scalar($material[$name] ?? '') ? (string) ($material[$name] ?? '') : '';
    $name = "items[$index][materials][$line]";
    $key = "items.$index.materials.$line";
@endphp

<tr class="align-top" data-material-row>
    <td>
        <select name="{{ $name }}[material_id]" aria-label="{{ __('Material') }}" data-material @class(['select select-sm w-full min-w-48', 'select-error' => $errors->has("$key.material_id")])>
            <option value="">{{ __('Choose a material') }}</option>
            @foreach ($materials as $option)
                <option value="{{ $option->id }}" data-price="{{ $option->latest_price }}" @selected($value('material_id') === (string) $option->id)>
                    {{ $option->code }} · {{ $option->name }} ({{ $option->unit->label() }}){{ $option->is_active ? '' : ' – '.__('Inactive') }}
                </option>
            @endforeach
        </select>
        @error("$key.material_id")<p class="label text-error">{{ $message }}</p>@enderror
    </td>
    <td>
        <input type="number" step="0.0001" min="0" name="{{ $name }}[quantity_per_unit]" value="{{ $value('quantity_per_unit') }}" aria-label="{{ __('Quantity per unit') }}" @class(['input input-sm w-28', 'input-error' => $errors->has("$key.quantity_per_unit")]) />
        @error("$key.quantity_per_unit")<p class="label text-error">{{ $message }}</p>@enderror
    </td>
    <td>
        <input type="number" step="1" min="0" name="{{ $name }}[unit_price]" value="{{ $value('unit_price') }}" aria-label="{{ __('Unit price') }}" data-material-price @class(['input input-sm w-36', 'input-error' => $errors->has("$key.unit_price")]) />
        @error("$key.unit_price")<p class="label text-error">{{ $message }}</p>@enderror
    </td>
    <td><input type="text" maxlength="255" name="{{ $name }}[notes]" value="{{ $value('notes') }}" aria-label="{{ __('Notes') }}" class="input input-sm w-full min-w-32" /></td>
    <td><button type="button" class="btn btn-ghost btn-sm" data-material-remove>{{ __('Delete') }}</button></td>
</tr>
