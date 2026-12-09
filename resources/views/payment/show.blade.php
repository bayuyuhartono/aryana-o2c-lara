@php
    use App\Domains\Payment\Enums\PaymentStatus;
    use App\Domains\Shared\Support\Rupiah;
    use App\Domains\Shared\Support\Terbilang;

    $title = $payment->receipt_number ?? __('Payment #:id', ['id' => $payment->id]);
    $isPending = $payment->status === PaymentStatus::Pending;
@endphp

<x-layouts.app :title="$title">
    <x-ui.page-header :title="$title" :subtitle="$payment->customer->company_name">
        <div class="flex flex-wrap items-center justify-end gap-2">
            <a href="{{ route('payments.index') }}" class="btn btn-ghost btn-sm">{{ __('Back') }}</a>
            @can('print', $payment)
                <a href="{{ route('payments.receipt', ['payment' => $payment, 'mode' => 'dot-matrix']) }}" class="btn btn-ghost btn-sm" target="_blank">{{ __('Print receipt dot matrix') }}</a>
                <a href="{{ route('payments.receipt', ['payment' => $payment, 'mode' => 'a4']) }}" class="btn btn-ghost btn-sm" target="_blank">{{ __('Print receipt PDF (A4)') }}</a>
            @endcan
            @if ($isPending)
                @can('update', $payment)
                    @if ($payment->invoiceAcceptsPayments())
                        <a href="{{ route('payments.edit', $payment) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
                    @endif
                @endcan
                @can('approve', $payment)
                    @if ($payment->invoiceAcceptsPayments())
                        <x-ui.confirm-modal id="verify-payment" :action="route('payments.verify', $payment)" method="POST"
                            :title="__('Verify payment?')" :message="__('It gets a receipt number and counts towards the invoice.')"
                            :trigger="__('Verify')" :confirm="__('Yes, verify')" trigger-class="btn btn-success btn-sm" confirm-class="btn btn-success" />
                    @endif
                    @include('quotation._reason-modal', ['id' => 'reject-payment', 'action' => route('payments.reject', $payment), 'title' => __('Reject payment?'), 'trigger' => __('Reject'), 'field' => 'rejection_reason', 'required' => true])
                @endcan
                @can('delete', $payment)
                    <x-ui.confirm-modal id="delete-payment" :action="route('payments.destroy', $payment)" :trigger="__('Delete')" />
                @endcan
            @endif
            @if ($payment->status === PaymentStatus::Verified)
                @can('approve', $payment)
                    @include('quotation._reason-modal', ['id' => 'void-payment', 'action' => route('payments.void', $payment), 'title' => __('Void payment?'), 'trigger' => __('Void'), 'field' => 'void_reason', 'required' => true])
                @endcan
            @endif
        </div>
    </x-ui.page-header>

    @if ($errors->any())
        <div role="alert" class="alert alert-error alert-soft">
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="card border border-base-300 bg-base-100">
        <dl class="card-body grid gap-4 sm:grid-cols-4">
            <div><dt class="text-muted">{{ __('Status') }}</dt><dd><x-ui.status-badge :status="$payment->status" /></dd></div>
            <div><dt class="text-muted">{{ __('Receipt number') }}</dt><dd class="font-medium">{{ $payment->receipt_number ?? '—' }}</dd></div>
            <div><dt class="text-muted">{{ __('Payment date') }}</dt><dd class="font-medium">{{ $payment->payment_date->format('d/m/Y') }}</dd></div>
            <div><dt class="text-muted">{{ __('Amount') }}</dt><dd class="font-medium">{{ Rupiah::format($payment->amount) }}</dd></div>
            @if ($payment->receipt_number)
                <div class="sm:col-span-4"><dt class="text-muted">{{ __('In words') }}</dt><dd class="italic">{{ Terbilang::rupiah($payment->amount) }}</dd></div>
            @endif
            <div><dt class="text-muted">{{ __('Payment method') }}</dt><dd>{{ $payment->method->label() }}</dd></div>
            <div><dt class="text-muted">{{ __('Reference') }}</dt><dd>{{ $payment->reference ?? '—' }}</dd></div>
            <div>
                <dt class="text-muted">{{ __('Invoice number') }}</dt>
                <dd>
                    @can('view', $payment->invoice)
                        <a class="link" href="{{ route('invoices.show', $payment->invoice) }}">{{ $payment->invoice->number }}</a>
                    @else
                        {{ $payment->invoice->number }}
                    @endcan
                </dd>
            </div>
            <div><dt class="text-muted">{{ __('Recorded by') }}</dt><dd>{{ $payment->createdBy?->name ?? '—' }}</dd></div>
            @if ($payment->verified_at)
                <div><dt class="text-muted">{{ __('Verified by') }}</dt><dd>{{ $payment->verifiedBy?->name ?? '—' }} · {{ $payment->verified_at->format('d/m/Y H:i') }}</dd></div>
            @endif
            @if ($payment->rejected_at)
                <div><dt class="text-muted">{{ __('Rejected by') }}</dt><dd>{{ $payment->rejectedBy?->name ?? '—' }} · {{ $payment->rejected_at->format('d/m/Y H:i') }}</dd></div>
            @endif
            @foreach (['notes' => __('Notes'), 'rejection_reason' => __('Rejection reason'), 'void_reason' => __('Void reason')] as $attribute => $label)
                @if ($payment->{$attribute})
                    <div class="sm:col-span-4"><dt class="text-muted">{{ $label }}</dt><dd class="whitespace-pre-line">{{ $payment->{$attribute} }}</dd></div>
                @endif
            @endforeach
        </dl>
    </div>

    <h2 class="text-lg font-bold">{{ __('History') }}</h2>
    <x-ui.table :empty="$activities->isEmpty()" :empty-message="__('No history yet.')">
        <x-slot:head><th>{{ __('Date') }}</th><th>{{ __('Activity') }}</th><th>{{ __('User') }}</th></x-slot:head>
        @foreach ($activities as $activity)
            <tr>
                <td class="whitespace-nowrap">{{ $activity->created_at->format('d/m/Y H:i') }}</td>
                <td>
                    {{ match ($activity->event) {
                        'created' => __('Payment recorded'),
                        'updated' => __('Data updated'),
                        default => PaymentStatus::tryFrom((string) $activity->event)?->label() ?? $activity->event,
                    } }}
                </td>
                <td>{{ $activity->causer?->name ?? __('System') }}</td>
            </tr>
        @endforeach
    </x-ui.table>
</x-layouts.app>
