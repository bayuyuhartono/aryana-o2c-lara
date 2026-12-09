<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $doc['title'] }} {{ $doc['number'] }}</title>
    {{-- dompdf reads inline CSS only; DejaVu Sans is bundled with it and covers Indonesian text. --}}
    <style>
        @page { margin: 28mm 18mm 20mm 18mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #0f172a; }
        .letterhead { position: fixed; top: -22mm; left: 0; right: 0; border-bottom: 1px solid #2563eb; padding-bottom: 3mm; }
        .letterhead .name { font-size: 15pt; font-weight: bold; color: #1d4ed8; }
        .letterhead .muted { color: #64748b; font-size: 8.5pt; }
        .letterhead img { float: left; height: 14mm; margin-right: 4mm; }
        h1 { font-size: 16pt; text-align: center; letter-spacing: 2px; margin: 0 0 4mm 0; }
        .void { border: 2px solid #b91c1c; color: #b91c1c; text-align: center; font-size: 22pt; font-weight: bold; padding: 2mm; margin-bottom: 4mm; }
        .void small { display: block; font-size: 9pt; font-weight: normal; }
        table { width: 100%; border-collapse: collapse; }
        table.meta td { vertical-align: top; padding: 1mm 2mm 1mm 0; }
        table.meta td.label { color: #64748b; width: 32mm; }
        table.items { margin-top: 4mm; }
        table.items th { background: #eff6ff; border: 1px solid #e2e8f0; padding: 2mm; text-align: left; }
        table.items td { border: 1px solid #e2e8f0; padding: 2mm; vertical-align: top; }
        table.items thead { display: table-header-group; }
        table.items tr { page-break-inside: avoid; }
        .num { text-align: right; white-space: nowrap; }
        /* Document numbers (INV-ACM/2026/12/001) must never break at the hyphen or slash. */
        .nowrap { white-space: nowrap; }
        table.totals { width: 62%; margin-left: 38%; margin-top: 4mm; }
        table.totals td { padding: 1mm 0; }
        table.totals tr.strong td { font-weight: bold; border-top: 1px solid #0f172a; }
        .words { margin-top: 4mm; font-style: italic; }
        .banks { margin-top: 4mm; font-size: 9pt; }
        table.sign { margin-top: 10mm; page-break-inside: avoid; }
        table.sign td { width: 33%; text-align: center; vertical-align: top; }
        table.sign .space { height: 20mm; }
    </style>
</head>
<body>
    <div class="letterhead">
        @if ($doc['company']['logo_path'] !== '' && is_file($doc['company']['logo_path']))
            <img src="{{ $doc['company']['logo_path'] }}" alt="">
        @endif
        <div class="name">{{ $doc['company']['name'] }}</div>
        <div class="muted">
            {{ $doc['company']['address'] }}<br>
            {{ trim(($doc['company']['phone'] !== '' ? __('Phone').' '.$doc['company']['phone'].'  ' : '').$doc['company']['email'].($doc['company']['npwp'] !== '' ? '  ·  '.__('NPWP').' '.$doc['company']['npwp'] : '')) }}
        </div>
    </div>

    <h1>{{ $doc['title'] }}</h1>

    @if ($doc['voided'])
        <div class="void">
            {{ __('VOIDED') }}
            <small>
                {{ \App\Domains\Shared\Print\PrintFormat::longDate($doc['voided']['at']) }}
                @if (filled($doc['voided']['reason'])) · {{ __('Reason') }}: {{ $doc['voided']['reason'] }} @endif
            </small>
        </div>
    @endif

    @yield('content')
</body>
</html>
