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
            <td class="label">{{ __('Shipping address') }}</td><td>: {{ $doc['customer']['address'] }}</td>
        </tr>
        <tr>
            <td class="label">{{ __('PO number') }}</td><td>: {{ $doc['purchase_order_number'] }}</td>
            <td class="label">{{ __('Vehicle number') }}</td><td>: {{ $doc['vehicle_number'] ?? '—' }}</td>
        </tr>
        <tr>
            <td class="label">{{ __('Customer PO number') }}</td><td>: {{ $doc['customer_po_number'] ?? '—' }}</td>
            <td class="label">{{ __('Driver name') }}</td><td>: {{ $doc['driver_name'] ?? '—' }}</td>
        </tr>
    </table>

    <table class="dm-items">
        <thead>
            <tr>
                <th>{{ __('No.') }}</th>
                <th>{{ __('Code') }}</th>
                <th>{{ __('Product') }}</th>
                <th class="num">{{ __('Qty') }}</th>
                <th>{{ __('Notes') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($doc['items'] as $item)
                <tr>
                    <td>{{ $item['no'] }}</td>
                    <td>{{ $item['code'] }}</td>
                    <td>{{ $item['name'] }}</td>
                    <td class="num">{{ PrintFormat::number($item['quantity']) }}</td>
                    <td>{{ $item['notes'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (filled($doc['notes']))
        <div class="dm-note">{{ __('Notes') }}: {{ $doc['notes'] }}</div>
    @endif

    <table class="dm-sign">
        <tr>
            <td>{{ __('Sent by') }}<div class="space"></div>(__________)<br>{{ __('Date') }}: ____/____/______</td>
            <td>{{ __('Driver') }}<div class="space"></div>({{ $doc['driver_name'] ?? '__________' }})<br>{{ __('Date') }}: ____/____/______</td>
            <td>{{ __('Received by') }}<div class="space"></div>({{ $doc['recipient_name'] ?? '__________' }})<br>{{ __('Date') }}: ____/____/______</td>
        </tr>
    </table>
@endsection
