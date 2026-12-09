@php
    use App\Domains\Quotation\Enums\QuotationStatus;
    use App\Domains\Shared\Enums\DiscountType;
    use App\Domains\Shared\Support\Rupiah;

    $title = $quotation->number ?? __('Draft #:id', ['id' => $quotation->id]);
    $isDraft = $quotation->status === QuotationStatus::Draft;
@endphp

<x-layouts.app :title="$title">
    <x-ui.page-header :title="$title" :subtitle="$customer['company_name']">
        <div class="flex flex-wrap items-center justify-end gap-2">
            <a href="{{ route('quotations.index') }}" class="btn btn-ghost btn-sm">{{ __('Back') }}</a>

            @if ($isDraft)
                @can('update', $quotation)
                    <a href="{{ route('quotations.edit', $quotation) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
                @endcan
                @can('send', $quotation)
                    <x-ui.confirm-modal id="send-quotation" :action="route('quotations.send', $quotation)" method="POST"
                        :title="__('Send quotation?')" :message="__('It gets a number and can no longer be edited.')"
                        :trigger="__('Send')" :confirm="__('Yes, send')" trigger-class="btn btn-primary btn-sm" confirm-class="btn btn-primary" />
                @endcan
                @can('delete', $quotation)
                    <x-ui.confirm-modal id="delete-quotation" :action="route('quotations.destroy', $quotation)" :trigger="__('Delete draft')" />
                @endcan
            @endif

            @can('approve', $quotation)
                @if ($quotation->status === QuotationStatus::Sent && ! $quotation->isPastValidity())
                    <x-ui.confirm-modal id="approve-quotation" :action="route('quotations.approve', $quotation)" method="POST"
                        :title="__('Mark as approved?')" :message="__('Record that the customer approved this quotation.')"
                        :trigger="__('Mark approved')" :confirm="__('Yes, approved')" trigger-class="btn btn-success btn-sm" confirm-class="btn btn-success" />
                @endif
                @if ($quotation->status->canTransitionTo(QuotationStatus::Rejected))
                    @include('quotation._reason-modal', ['id' => 'reject-quotation', 'action' => route('quotations.reject', $quotation), 'title' => __('Mark as rejected?'), 'trigger' => __('Mark rejected'), 'field' => 'rejection_reason', 'required' => false])
                @endif
                @if ($quotation->status->canTransitionTo(QuotationStatus::Voided))
                    @include('quotation._reason-modal', ['id' => 'void-quotation', 'action' => route('quotations.void', $quotation), 'title' => __('Void quotation?'), 'trigger' => __('Void'), 'field' => 'void_reason', 'required' => true])
                @endif
            @endcan

            {{-- Routes owned by the purchase order domain. --}}
            @if ($quotation->status === QuotationStatus::Approved)
                @can('purchase_order.create')
                    <form method="POST" action="{{ route('quotations.purchase-order.store', $quotation) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('Create PO') }}</button>
                    </form>
                @endcan
            @endif
            @if ($quotation->status === QuotationStatus::Converted)
                @can('purchase_order.read')
                    <a href="{{ route('quotations.purchase-order.show', $quotation) }}" class="btn btn-primary btn-sm">{{ __('View PO') }}</a>
                @endcan
            @endif

            @can('create', App\Domains\Quotation\Models\Quotation::class)
                <form method="POST" action="{{ route('quotations.duplicate', $quotation) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm">{{ __('Duplicate') }}</button>
                </form>
            @endcan
        </div>
    </x-ui.page-header>

    @if ($errors->any())
        <div role="alert" class="alert alert-error alert-soft">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card border border-base-300 bg-base-100">
        <dl class="card-body grid gap-4 sm:grid-cols-4">
            <div><dt class="text-muted">{{ __('Status') }}</dt><dd><x-ui.status-badge :status="$quotation->status" /></dd></div>
            <div><dt class="text-muted">{{ __('Document date') }}</dt><dd class="font-medium">{{ $quotation->document_date->format('d/m/Y') }}</dd></div>
            <div><dt class="text-muted">{{ __('Valid until') }}</dt><dd class="font-medium">{{ $quotation->valid_until->format('d/m/Y') }}</dd></div>
            <div><dt class="text-muted">{{ __('Payment term (days)') }}</dt><dd class="font-medium">{{ $quotation->payment_term_days ?? '—' }}</dd></div>
            <div class="sm:col-span-2">
                <dt class="text-muted">{{ __('Billing address') }}</dt>
                <dd class="whitespace-pre-line">{{ $customer['billing_address'] }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-muted">{{ __('Shipping address') }}</dt>
                <dd class="whitespace-pre-line">{{ $customer['shipping_address'] }}</dd>
            </div>
            <div class="sm:col-span-2"><dt class="text-muted">{{ __('Contact person') }}</dt><dd>{{ $customer['pic_name'] }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-muted">{{ __('Created by') }}</dt><dd>{{ $quotation->createdBy?->name ?? '—' }}</dd></div>
            @foreach (['payment_terms_note' => __('Payment terms note'), 'notes' => __('Notes'), 'rejection_reason' => __('Rejection reason'), 'void_reason' => __('Void reason')] as $attribute => $label)
                @if ($quotation->{$attribute})
                    <div class="sm:col-span-4"><dt class="text-muted">{{ $label }}</dt><dd class="whitespace-pre-line">{{ $quotation->{$attribute} }}</dd></div>
                @endif
            @endforeach
        </dl>
    </div>

    <x-ui.table>
        <x-slot:head>
            <th>{{ __('Product') }}</th>
            <th>{{ __('Notes') }}</th>
            <th class="text-right">{{ __('Quantity') }}</th>
            <th class="text-right">{{ __('Unit price') }}</th>
            <th class="text-right">{{ __('Subtotal') }}</th>
        </x-slot:head>
        @foreach ($quotation->items as $item)
            <tr>
                <td>{{ $item->product_code }} · {{ $item->product_name }}</td>
                <td>{{ $item->notes ?? '—' }}</td>
                <td class="text-right">{{ $item->quantity }}</td>
                <td class="text-right whitespace-nowrap">{{ Rupiah::format($item->unit_price) }}</td>
                <td class="text-right whitespace-nowrap">{{ Rupiah::format($item->line_subtotal) }}</td>
            </tr>
        @endforeach
    </x-ui.table>

    <div class="card ml-auto w-full max-w-md border border-base-300 bg-base-100">
        <dl class="card-body gap-2">
            @php
                $discountLabel = $quotation->discount_type === DiscountType::Percentage
                    ? __('Discount').' ('.rtrim(rtrim($quotation->discount_value, '0'), '.').'%)'
                    : __('Discount');
            @endphp
            @foreach ([
                [__('Subtotal'), $quotation->subtotal],
                [$discountLabel, $quotation->discount_amount],
                [__('Tax base'), $quotation->tax_base],
                [__('VAT').($quotation->vat_rate !== null ? ' ('.rtrim(rtrim($quotation->vat_rate, '0'), '.').'%)' : ''), $quotation->vat_amount],
                [__('Total'), $quotation->grand_total],
                [__('Income Tax Art. 23').($quotation->income_tax23_rate !== null ? ' ('.rtrim(rtrim($quotation->income_tax23_rate, '0'), '.').'%)' : ''), $quotation->income_tax23_amount],
                [__('Amount due'), $quotation->amount_due],
            ] as [$label, $amount])
                <div class="flex justify-between gap-4">
                    <dt>{{ $label }}</dt>
                    <dd class="font-medium whitespace-nowrap">{{ Rupiah::format($amount) }}</dd>
                </div>
            @endforeach
        </dl>
    </div>

    <h2 class="text-lg font-bold">{{ __('History') }}</h2>

    <x-ui.table :empty="$activities->isEmpty()" :empty-message="__('No history yet.')">
        <x-slot:head>
            <th>{{ __('Date') }}</th>
            <th>{{ __('Activity') }}</th>
            <th>{{ __('User') }}</th>
        </x-slot:head>
        @foreach ($activities as $activity)
            <tr>
                <td class="whitespace-nowrap">{{ $activity->created_at->format('d/m/Y H:i') }}</td>
                <td>
                    {{ match ($activity->event) {
                        'created' => __('Draft created'),
                        'updated' => __('Draft updated'),
                        default => QuotationStatus::tryFrom((string) $activity->event)?->label() ?? $activity->event,
                    } }}
                </td>
                <td>{{ $activity->causer?->name ?? __('System') }}</td>
            </tr>
        @endforeach
    </x-ui.table>
</x-layouts.app>
