@php
    $customer ??= null;
    $isSameAddress = old('_token') !== null
        ? (bool) old('billing_same_as_shipping')
        : $customer !== null && $customer->billing_address === $customer->shipping_address;
@endphp

<div class="grid gap-x-6 md:grid-cols-2">
    <x-ui.field name="code" :label="__('Code')" :value="$customer?->code" required maxlength="30" />
    <x-ui.field name="company_name" :label="__('Company name')" :value="$customer?->company_name" required />
    <x-ui.field name="npwp" :label="__('NPWP')" :value="$customer?->formatted_npwp" :hint="__('Optional, 15 or 16 digits.')" />
    <x-ui.field name="pic_name" :label="__('PIC name')" :value="$customer?->pic_name" required />
    <x-ui.field name="pic_phone" :label="__('PIC phone')" :value="$customer?->pic_phone" />
    <x-ui.field name="pic_email" :label="__('PIC email')" type="email" :value="$customer?->pic_email" />
    <x-ui.textarea-field name="shipping_address" :label="__('Shipping address')" :value="$customer?->shipping_address" required />

    <div>
        <x-ui.textarea-field name="billing_address" :label="__('Billing address')" :value="$customer?->billing_address" />
        <label class="label gap-2">
            <input type="checkbox" id="billing_same_as_shipping" name="billing_same_as_shipping" value="1" class="checkbox checkbox-sm" @checked($isSameAddress) />
            {{ __('Billing address is the same as the shipping address') }}
        </label>
    </div>
</div>

<script>
    (() => {
        const checkbox = document.getElementById('billing_same_as_shipping');
        const shipping = document.getElementById('shipping_address');
        const billing = document.getElementById('billing_address');
        const sync = () => {
            billing.readOnly = checkbox.checked;

            if (checkbox.checked) {
                billing.value = shipping.value;
            }
        };

        checkbox.addEventListener('change', sync);
        shipping.addEventListener('input', sync);
        sync();
    })();
</script>
