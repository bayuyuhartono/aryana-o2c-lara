<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $doc['title'] }} {{ $doc['number'] }}</title>
    <x-ui.favicons />
    @vite('resources/css/print/dot-matrix.css')
</head>
<body>
    <div class="dm-page">
        <div class="dm-toolbar">
            <button type="button" onclick="window.print()">{{ __('Print') }}</button>
            <a href="{{ $doc['back_url'] }}">{{ __('Back') }}</a>
        </div>

        @include('print._dm-letterhead', ['company' => $doc['company']])

        <div class="dm-title">{{ $doc['title'] }}</div>

        @if ($doc['voided'])
            @include('print._dm-void', ['voided' => $doc['voided']])
        @endif

        @yield('content')
    </div>

    <script>
        window.addEventListener('load', () => window.print());
    </script>
</body>
</html>
