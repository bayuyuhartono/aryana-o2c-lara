@php
    $material ??= null;
    $currentUnit = old('unit', $material?->unit->value);
@endphp

<div class="grid gap-x-6 md:grid-cols-2">
    <x-ui.field name="code" :label="__('Code')" :value="$material?->code" required maxlength="30" autocomplete="off" />
    <x-ui.field name="name" :label="__('Name')" :value="$material?->name" required maxlength="255" />

    <fieldset class="fieldset">
        <label class="fieldset-legend" for="unit">{{ __('Unit') }}</label>
        <select id="unit" name="unit" required @class(['select w-full', 'select-error' => $errors->has('unit')])>
            <option value="" disabled @selected(! $currentUnit)>{{ __('Choose a unit') }}</option>
            @foreach ($units as $unit)
                <option value="{{ $unit->value }}" @selected($currentUnit === $unit->value)>{{ $unit->label() }}</option>
            @endforeach
        </select>
        @error('unit')
            <p class="label text-error">{{ $message }}</p>
        @enderror
    </fieldset>

    <x-ui.field name="stock" :label="__('Stock')" type="number" step="0.0001" min="0" :value="$material?->stock" :hint="__('For information only; it is not updated automatically.')" />

    @if ($material === null)
        <x-ui.field name="latest_price" :label="__('Initial price')" type="number" step="1" min="0" required />
    @endif
</div>
