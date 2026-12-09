@extends('print.dot-matrix-layout')

@section('content')
    @php use App\Domains\Shared\Print\PrintFormat; @endphp

    <table class="dm-meta">
        <tr><td class="label">{{ __('Receipt number') }}</td><td>: {{ $doc['number'] }}</td></tr>
        <tr><td class="label">{{ __('Payment date') }}</td><td>: {{ PrintFormat::shortDate($doc['date']) }}</td></tr>
        <tr><td class="label">{{ __('Received from') }}</td><td>: {{ $doc['received_from'] }}</td></tr>
        <tr><td class="label">{{ __('The sum of') }}</td><td>: <strong>{{ $doc['in_words'] }}</strong></td></tr>
        <tr>
            <td class="label">{{ __('For payment of') }}</td>
            <td>: {{ __('Invoice :number', ['number' => $doc['invoice_number']]) }}, {{ __('PO :number', ['number' => $doc['purchase_order_number']]) }}
                ({{ $doc['is_settlement'] ? __('settlement') : __('partial payment') }}@if ($doc['installment_number'] > 1), {{ __('payment no. :n', ['n' => $doc['installment_number']]) }}@endif)</td>
        </tr>
        <tr><td class="label">{{ __('Payment method') }}</td><td>: {{ $doc['method'] }}@if (filled($doc['reference'])) · {{ __('Reference') }} {{ $doc['reference'] }}@endif</td></tr>
    </table>

    <table class="dm-items">
        <tr>
            <th>{{ __('Amount') }}</th>
            <td class="num"><strong>Rp {{ PrintFormat::number($doc['amount']) }}</strong></td>
        </tr>
    </table>

    <table class="dm-sign">
        <tr>
            <td>{{ __('Received by') }}, {{ PrintFormat::shortDate($doc['date']) }}<div class="space"></div>({{ $doc['company']['name'] }})</td>
        </tr>
    </table>
@endsection
