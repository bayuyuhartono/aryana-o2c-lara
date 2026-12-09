@extends('print.dot-matrix-layout')

@section('content')
    @php use App\Domains\Shared\Print\PrintFormat; @endphp

    <table class="dm-meta">
        <tr>
            <td class="label">{{ __('Number') }}</td><td>: {{ $doc['number'] }}</td>
            <td class="label">{{ __('Customer') }}</td><td>: {{ $doc['customer']['name'] }}</td>
        </tr>
        <tr>
            <td class="label">{{ __('Date') }}</td><td>: {{ PrintFormat::shortDate($doc['date']) }}</td>
            <td class="label">{{ __('Billing address') }}</td><td>: {{ $doc['customer']['address'] }}</td>
        </tr>
        <tr>
            <td class="label">{{ __('Due date') }}</td><td>: {{ PrintFormat::shortDate($doc['due_date']) }}</td>
            <td class="label">{{ __('NPWP') }}</td><td>: {{ $doc['customer']['npwp'] ?? '—' }}</td>
        </tr>
        <tr>
            <td class="label">{{ __('PO number') }}</td><td>: {{ $doc['purchase_order_number'] }}</td>
            <td class="label">{{ __('Customer PO number') }}</td><td>: {{ $doc['customer_po_number'] ?? '—' }}</td>
        </tr>
        <tr>
            <td class="label">{{ __('Delivery Notes') }}</td><td colspan="3">: {{ implode(', ', $doc['delivery_note_numbers']) }}</td>
        </tr>
    </table>

    <table class="dm-items">
        <thead>
            <tr>
                <th>{{ __('No.') }}</th>
                <th>{{ __('Product') }}</th>
                <th class="num">{{ __('Qty') }}</th>
                <th class="num">{{ __('Unit price') }}</th>
                <th class="num">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($doc['items'] as $item)
                <tr>
                    <td>{{ $item['no'] }}</td>
                    <td>{{ $item['name'] }}</td>
                    <td class="num">{{ PrintFormat::number($item['quantity']) }}</td>
                    <td class="num">{{ PrintFormat::number($item['unit_price']) }}</td>
                    <td class="num">{{ PrintFormat::number($item['line_total']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @php $totals = $doc['totals']; @endphp
    <table class="dm-totals">
        <tr><td>{{ __('Subtotal') }}</td><td class="num">{{ PrintFormat::number($totals['subtotal']) }}</td></tr>
        <tr><td>{{ __('Discount') }}</td><td class="num">{{ PrintFormat::number($totals['discount']) }}</td></tr>
        <tr><td>{{ __('Tax base') }}</td><td class="num">{{ PrintFormat::number($totals['dpp']) }}</td></tr>
        @if ($totals['vat_rate'] !== null)
        <tr><td>{{ __('VAT') }}@if ($totals['vat_rate']) ({{ PrintFormat::rate($totals['vat_rate']) }}%)@endif</td><td class="num">{{ PrintFormat::number($totals['vat']) }}</td></tr>
        @endif
        <tr><td><strong>{{ __('Total') }}</strong></td><td class="num"><strong>{{ PrintFormat::number($totals['total']) }}</strong></td></tr>
        @if ($totals['income_tax23_rate'] !== null)
        <tr><td>{{ __('Income Tax Art. 23') }}@if ($totals['income_tax23_rate']) ({{ PrintFormat::rate($totals['income_tax23_rate']) }}%)@endif</td><td class="num">{{ PrintFormat::number($totals['income_tax23'] > 0 ? -$totals['income_tax23'] : 0) }}</td></tr>
        @endif
        <tr><td><strong>{{ __('Amount to pay') }}</strong></td><td class="num"><strong>{{ PrintFormat::number($totals['amount_due']) }}</strong></td></tr>
    </table>

    <div class="dm-note">{{ __('In words') }}: {{ $doc['in_words'] }}</div>

    @if ($doc['bank_accounts'] !== [])
        <div class="dm-note">{{ __('Payment to') }}: {{ implode(' / ', $doc['bank_accounts']) }}</div>
    @endif
    @if (filled($doc['notes']))
        <div class="dm-note">{{ __('Notes') }}: {{ $doc['notes'] }}</div>
    @endif

    <table class="dm-sign">
        <tr>
            <td>{{ __('Received by') }}<div class="space"></div>(__________)</td>
            <td>{{ __('Yours faithfully') }}<div class="space"></div>({{ $doc['company']['name'] }})</td>
        </tr>
    </table>
@endsection
