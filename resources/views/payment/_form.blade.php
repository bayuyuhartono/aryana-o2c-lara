@php
    $scalar = fn (string $key, mixed $default): string => is_scalar($value = old($key, $default)) ? (string) $value : '';
    $currentMethod = $scalar('method', $payment->method?->value);
@endphp

@error('invoice')<div role="alert" class="alert alert-error alert-soft">{{ $message }}</div>@enderror

<div class="grid gap-x-6 md:grid-cols-2">
    <x-ui.field name="payment_date" :label="__('Payment date')" type="date" :value="$payment->payment_date?->toDateString()" required />
    <x-ui.field name="amount" :label="__('Amount')" type="number" min="1" max="{{ $recordable }}" step="1" :value="$payment->amount" required
        :hint="__('At most :max can still be recorded.', ['max' => App\Domains\Shared\Support\Rupiah::format($recordable)])" />

    <fieldset class="fieldset">
        <label class="fieldset-legend" for="method">{{ __('Payment method') }}</label>
        <select id="method" name="method" required @class(['select w-full', 'select-error' => $errors->has('method')])>
            <option value="" disabled @selected($currentMethod === '')>{{ __('Choose a payment method') }}</option>
            @foreach ($methods as $method)
                <option value="{{ $method->value }}" @selected($currentMethod === $method->value)>{{ $method->label() }}</option>
            @endforeach
        </select>
        @error('method')<p class="label text-error">{{ $message }}</p>@enderror
    </fieldset>

    <x-ui.field name="reference" :label="__('Reference')" :value="$payment->reference" maxlength="100" :hint="__('Bank reference or giro number.')" />
    <div class="md:col-span-2"><x-ui.textarea-field name="notes" :label="__('Notes')" :value="$payment->notes" /></div>
</div>
