@php
    $submitted = old('_token') !== null;
    $selected = $submitted && is_array(old('delivery_note_ids')) ? array_map('strval', array_filter(old('delivery_note_ids'), 'is_scalar')) : array_map('strval', $chosen);
@endphp

@error('purchase_order')<div role="alert" class="alert alert-error alert-soft">{{ $message }}</div>@enderror

<div class="grid gap-x-6 md:grid-cols-2">
    <x-ui.field name="document_date" :label="__('Document date')" type="date" :value="$invoice->document_date?->toDateString()" required />
    <div class="md:col-span-2"><x-ui.textarea-field name="billing_address" :label="__('Billing address')" :value="$invoice->billing_address" required /></div>
</div>

<h2 class="mt-4 text-lg font-semibold">{{ __('Delivery notes to invoice') }}</h2>
<p class="text-muted">{{ __('A delivery note is invoiced whole. Quantities and prices come from the delivery notes and the purchase order.') }}</p>
@error('delivery_note_ids')<p class="text-sm text-error">{{ $message }}</p>@enderror

@if ($noteRows === [])
    <p class="text-muted">{{ __('There are no delivery notes left to invoice.') }}</p>
@endif

<div class="flex flex-col gap-3" id="invoice-notes">
    @foreach ($noteRows as $index => $row)
        @php($note = $row['note'])
        <label class="card cursor-pointer border border-base-300 bg-base-100">
            <div class="card-body gap-2 p-4">
                <div class="flex flex-wrap items-center gap-3">
                    <input type="checkbox" name="delivery_note_ids[]" value="{{ $note->id }}" class="checkbox" data-subtotal="{{ $row['lines']->sum('line_total') }}" @checked(in_array((string) $note->id, $selected, true)) />
                    <span class="font-medium">{{ $note->number }}</span>
                    <span class="text-muted">{{ $note->document_date->format('d/m/Y') }}</span>
                    <span class="ml-auto font-medium">{{ App\Domains\Shared\Support\Rupiah::format($row['lines']->sum('line_total')) }}</span>
                </div>
                <ul class="text-sm text-muted">
                    @foreach ($row['lines'] as $line)
                        <li>{{ $line['product_code'] }} · {{ $line['product_name'] }}: {{ $line['quantity'] }} × {{ App\Domains\Shared\Support\Rupiah::format($line['unit_price']) }}</li>
                    @endforeach
                </ul>
                @foreach ($errors->get('delivery_note_ids.'.$index) as $message)
                    <p class="label text-error">{{ $message }}</p>
                @endforeach
            </div>
        </label>
    @endforeach
</div>

<div class="flex justify-between gap-4 rounded-box border border-base-300 p-4">
    <span>{{ __('Subtotal of the chosen delivery notes (estimate)') }}</span>
    <strong id="invoice-preview" data-empty="{{ App\Domains\Shared\Support\Rupiah::format(0) }}">{{ App\Domains\Shared\Support\Rupiah::format(0) }}</strong>
</div>
<p class="text-sm text-muted">{{ __('Discount and taxes are calculated when the draft is saved and again when it is issued.') }}</p>

<x-ui.textarea-field name="notes" :label="__('Notes')" :value="$invoice->notes" />

<script>
    (() => {
        const boxes = document.querySelectorAll('#invoice-notes input[type=checkbox]');
        const preview = document.getElementById('invoice-preview');
        const format = (value) => (value < 0 ? '-' : '') + 'Rp ' + String(Math.abs(value)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        const update = () => {
            preview.textContent = format([...boxes].filter((box) => box.checked).reduce((sum, box) => sum + Number(box.dataset.subtotal), 0));
        };

        boxes.forEach((box) => box.addEventListener('change', update));
        update();
    })();
</script>
