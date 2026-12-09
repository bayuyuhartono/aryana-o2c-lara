<tr>
    <td class="align-top">
        <select name="items[{{ $index }}][material_id]" aria-label="{{ __('Material') }}" @class(['select select-sm w-full min-w-48', 'select-error' => $errors->has("items.{$index}.material_id")])>
            <option value="">{{ __('Choose a material') }}</option>
            @foreach ($materials as $material)
                {{-- An inactive material is only offered on the row that already has it selected. --}}
                @continue(! $material->is_active && (string) ($row['material_id'] ?? '') !== (string) $material->id)
                <option value="{{ $material->id }}" @selected((string) ($row['material_id'] ?? '') === (string) $material->id)>
                    {{ $material->code }} — {{ $material->name }} ({{ $material->unit->label() }}){{ $material->is_active ? '' : ' — '.__('Inactive') }}
                </option>
            @endforeach
        </select>
        @error("items.{$index}.material_id")
            <p class="text-xs text-error">{{ $message }}</p>
        @enderror
    </td>
    <td class="align-top">
        <input type="number" step="0.0001" min="0.0001" name="items[{{ $index }}][quantity]" value="{{ $row['quantity'] ?? '' }}" aria-label="{{ __('Quantity per unit') }}" @class(['input input-sm w-32', 'input-error' => $errors->has("items.{$index}.quantity")]) />
        @error("items.{$index}.quantity")
            <p class="text-xs text-error">{{ $message }}</p>
        @enderror
    </td>
    <td class="align-top">
        <input type="text" maxlength="255" name="items[{{ $index }}][notes]" value="{{ $row['notes'] ?? '' }}" aria-label="{{ __('Notes') }}" @class(['input input-sm w-full', 'input-error' => $errors->has("items.{$index}.notes")]) />
        @error("items.{$index}.notes")
            <p class="text-xs text-error">{{ $message }}</p>
        @enderror
    </td>
    <td class="align-top">
        <button type="button" class="btn btn-ghost btn-sm" data-bom-remove>{{ __('Remove') }}</button>
    </td>
</tr>
