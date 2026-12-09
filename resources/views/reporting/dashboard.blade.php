@php
    use App\Domains\Shared\Support\Rupiah;

    $money = fn (int $amount): string => Rupiah::format($amount);
    $count = fn (int $number): string => number_format($number, 0, ',', '.');
    $deliveredTotal = $current->deliveredQuantity + $current->remainingQuantity;
    $deliveredPercent = $deliveredTotal > 0 ? round($current->deliveredQuantity / $deliveredTotal * 100) : 0;
    $pipeline = [
        [__('Quotations sent'), $current->pipelineQuotations],
        [__('Purchase orders issued'), $current->pipelineOrders],
        [__('Delivery notes issued'), $current->pipelineDeliveryNotes],
        [__('Invoices issued'), $current->pipelineInvoices],
        [__('Purchase orders closed'), $current->pipelineClosedOrders],
    ];
    $pipelineMax = max(1, ...array_column($pipeline, 1));
@endphp

<x-layouts.app :title="__('Dashboard')">
    <x-ui.page-header :title="__('Dashboard')" :subtitle="__('Welcome, :name.', ['name' => auth()->user()->name])" />

    <form method="GET" action="{{ route('dashboard') }}" class="card mt-6 border border-base-300 bg-base-100">
        <div class="card-body flex-row flex-wrap items-end gap-4 p-5">
            <fieldset class="fieldset">
                <label class="fieldset-legend" for="from">{{ __('From') }}</label>
                <input type="date" id="from" name="from" value="{{ $range->from->toDateString() }}" @class(['input', 'input-error' => $errors->has('from')])>
                @error('from') <p class="label text-error">{{ $message }}</p> @enderror
            </fieldset>
            <fieldset class="fieldset">
                <label class="fieldset-legend" for="to">{{ __('To') }}</label>
                <input type="date" id="to" name="to" value="{{ $range->to->toDateString() }}" @class(['input', 'input-error' => $errors->has('to')])>
                @error('to') <p class="label text-error">{{ $message }}</p> @enderror
            </fieldset>
            <label class="label cursor-pointer gap-2 pb-2">
                <input type="checkbox" name="compare" value="1" class="checkbox checkbox-primary checkbox-sm" @checked($comparisonRange)>
                {{ __('Compare with last year (YoY)') }}
            </label>
            <div class="flex gap-2 pb-1">
                <button type="submit" class="btn btn-primary">{{ __('Apply') }}</button>
                <a href="{{ route('dashboard') }}" class="btn btn-ghost">{{ __('Reset') }}</a>
            </div>
        </div>
    </form>

    @if ($comparisonRange)
        <p class="mt-3 text-sm text-muted">
            {{ __('Compared with :from to :to', ['from' => $comparisonRange->from->format('d/m/Y'), 'to' => $comparisonRange->to->format('d/m/Y')]) }}
        </p>
    @endif

    <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @include('reporting._kpi-card', [
            'label' => __('Quotation value'), 'key' => 'quotation_total', 'changes' => $changes,
            'value' => $money($current->quotationTotal),
            'detail' => __(':count documents', ['count' => $count($current->quotationCount)]),
            'previousValue' => $previous ? $money($previous->quotationTotal) : null,
        ])

        @include('reporting._kpi-card', [
            'label' => __('Active purchase orders'), 'key' => 'active_order_total', 'changes' => $changes,
            'value' => $money($current->activeOrderTotal),
            'detail' => __(':count documents', ['count' => $count($current->activeOrderCount)]),
            'previousValue' => $previous ? $money($previous->activeOrderTotal) : null,
        ])

        @include('reporting._kpi-card', [
            'label' => __('Delivered vs remaining'), 'key' => 'delivered_quantity', 'changes' => $changes,
            'value' => $count($current->deliveredQuantity).' / '.$count($current->remainingQuantity),
            'detail' => __(':percent% delivered', ['percent' => $deliveredPercent]),
            'previousValue' => $previous ? $count($previous->deliveredQuantity) : null,
        ])
        {{-- progress bar for delivery sits below the card grid row --}}

        @include('reporting._kpi-card', [
            'label' => __('Outstanding invoices'), 'key' => 'outstanding_amount', 'changes' => $changes,
            'value' => $money($current->outstandingAmount),
            'detail' => __(':count invoices, :overdue overdue (:amount)', [
                'count' => $count($current->outstandingInvoiceCount),
                'overdue' => $count($current->overdueInvoiceCount),
                'amount' => $money($current->overdueAmount),
            ]),
            'previousValue' => $previous ? $money($previous->outstandingAmount) : null,
        ])

        @include('reporting._kpi-card', [
            'label' => __('Paid revenue'), 'key' => 'paid_revenue', 'changes' => $changes,
            'value' => $money($current->paidRevenue),
            'detail' => __('Closed invoices'),
            'previousValue' => $previous ? $money($previous->paidRevenue) : null,
        ])
    </div>

    <div class="card mt-4 border border-base-300 bg-base-100">
        <div class="card-body gap-2 p-5">
            <div class="flex justify-between text-sm">
                <span class="text-muted">{{ __('Delivery progress') }}</span>
                <span>{{ $deliveredPercent }}%</span>
            </div>
            <progress class="progress progress-primary w-full" value="{{ $deliveredPercent }}" max="100" aria-label="{{ __('Delivery progress') }}"></progress>
        </div>
    </div>

    <div class="card mt-6 border border-base-300 bg-base-100">
        <div class="card-body p-5">
            <h2 class="card-title text-lg">{{ __('Document pipeline') }}</h2>
            <ol class="mt-2 grid gap-4 md:grid-cols-5">
                @foreach ($pipeline as $index => [$stage, $total])
                    <li class="flex flex-col gap-2">
                        <span class="text-sm text-muted">{{ $index + 1 }}. {{ $stage }}</span>
                        <span class="text-2xl font-bold">{{ $count($total) }}</span>
                        <progress class="progress progress-primary w-full" value="{{ $total }}" max="{{ $pipelineMax }}" aria-label="{{ $stage }}"></progress>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
</x-layouts.app>
