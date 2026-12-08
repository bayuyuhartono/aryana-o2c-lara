@props([
    'name',
    'label',
    'value' => null,
    'hint' => null,
])

@php
    // Flashed input can be an array when the request was tampered with.
    $oldValue = old($name, $value);
    $inputValue = is_array($oldValue) ? $value : $oldValue;
@endphp

<fieldset class="fieldset">
    <label class="fieldset-legend" for="{{ $name }}">{{ $label }}</label>

    <textarea
        id="{{ $name }}"
        name="{{ $name }}"
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
        {{ $attributes->merge(['rows' => 3])->class(['textarea w-full', 'textarea-error' => $errors->has($name)]) }}
    >{{ $inputValue }}</textarea>

    @error($name)
        <p id="{{ $name }}-error" class="label text-error">{{ $message }}</p>
    @elseif ($hint)
        <p class="label text-muted">{{ $hint }}</p>
    @enderror
</fieldset>
