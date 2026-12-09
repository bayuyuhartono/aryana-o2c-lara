<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $report->title() }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111; }
        h1 { font-size: 15px; margin: 0 0 4px; }
        p { margin: 0 0 2px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #999; padding: 3px 5px; }
        th { background: #e5e7eb; text-align: left; }
        .num { text-align: right; }
        .total td { font-weight: bold; background: #f3f4f6; }
    </style>
</head>
<body>
    @php use App\Domains\Reporting\Support\ReportValueFormatter; @endphp
    <h1>{{ $report->title() }}</h1>
    @foreach ($summary as $line)
        <p>{{ $line }}</p>
    @endforeach
    @if ($report->note())
        <p><em>{{ $report->note() }}</em></p>
    @endif

    <table>
        <thead>
            <tr>
                @foreach ($report->columns() as $column)
                    <th @class(['num' => $column->isNumeric()])>{{ $column->label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($report->columns() as $column)
                        <td @class(['num' => $column->isNumeric()])>{{ ReportValueFormatter::format($column->type, $row[$column->key] ?? null) }}</td>
                    @endforeach
                </tr>
            @endforeach
            @if ($totals !== [])
                <tr class="total">
                    @foreach ($report->columns() as $column)
                        <td @class(['num' => $column->isNumeric()])>
                            @if (array_key_exists($column->key, $totals))
                                {{ ReportValueFormatter::format($column->type, $totals[$column->key]) }}
                            @elseif ($loop->first)
                                {{ __('Total') }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endif
        </tbody>
    </table>

    @foreach ($summaries as $summary)
        <table style="width: 50%;">
            <thead><tr><th colspan="2">{{ $summary->title }}</th></tr></thead>
            <tbody>
                @foreach ($summary->rows as $label => $value)
                    <tr>
                        <td>{{ $label }}</td>
                        <td class="num">{{ ReportValueFormatter::format($summary->type, $value) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</body>
</html>
