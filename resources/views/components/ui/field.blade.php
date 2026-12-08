@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'hint' => null,
])

@php
    $isPassword = $type === 'password';
    // Flashed input can be an array when the request was tampered with.
    $oldValue = old($name, $value);
    $inputValue = is_array($oldValue) ? $value : $oldValue;
@endphp

<fieldset class="fieldset">
    <label class="fieldset-legend" for="{{ $attributes->get('id', $name) }}">{{ $label }}</label>

    <input
        id="{{ $attributes->get('id', $name) }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @unless ($isPassword) value="{{ $inputValue }}" @endunless
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
        {{ $attributes->except('id')->class(['input w-full', 'input-error' => $errors->has($name)]) }}
    />

    @error($name)
        <p id="{{ $name }}-error" class="label text-error">{{ $message }}</p>
    @elseif ($hint)
        <p class="label text-muted">{{ $hint }}</p>
    @enderror
</fieldset>
