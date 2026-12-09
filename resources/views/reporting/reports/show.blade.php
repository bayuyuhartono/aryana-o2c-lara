@php
    use App\Domains\Reporting\Enums\ReportFilter;
    use App\Domains\Reporting\Support\ReportValueFormatter;

    $filters = $report->filters();
    $has = fn (ReportFilter $filter): bool => in_array($filter, $filters, true);
    $exportQuery = request()->except(['page', 'format']);
@endphp

<x-layouts.app :title="$report->title()">
    <x-ui.page-header :title="$report->title()">
        <a href="{{ route('reports.index') }}" class="btn btn-ghost">{{ __('All reports') }}</a>
        @can('report.print')
            <a href="{{ route('reports.export', ['key' => $report->key(), 'format' => 'xlsx'] + $exportQuery) }}" class="btn btn-outline">{{ __('Export Excel') }}</a>
            <a href="{{ route('reports.export', ['key' => $report->key(), 'format' => 'pdf'] + $exportQuery) }}" class="btn btn-outline">{{ __('Export PDF') }}</a>
        @endcan
    </x-ui.page-header>

    <form method="GET" action="{{ route('reports.show', $report->key()) }}" class="card mt-6 border border-base-300 bg-base-100">
        <div class="card-body flex-row flex-wrap items-end gap-4 p-5">
            @if ($has(ReportFilter::DateRange))
                <fieldset class="fieldset">
                    <label class="fieldset-legend" for="from">{{ __('From') }}</label>
                    <input type="date" id="from" name="from" value="{{ $criteria->range->from->toDateString() }}" @class(['input', 'input-error' => $errors->has('from')])>
                    @error('from') <p class="label text-error">{{ $message }}</p> @enderror
                </fieldset>
                <fieldset class="fieldset">
                    <label class="fieldset-legend" for="to">{{ __('To') }}</label>
                    <input type="date" id="to" name="to" value="{{ $criteria->range->to->toDateString() }}" @class(['input', 'input-error' => $errors->has('to')])>
                    @error('to') <p class="label text-error">{{ $message }}</p> @enderror
                </fieldset>
            @endif

            @if ($has(ReportFilter::AsOfDate))
                <fieldset class="fieldset">
                    <label class="fieldset-legend" for="as_of">{{ __('As of date') }}</label>
                    <input type="date" id="as_of" name="as_of" value="{{ $criteria->asOfDate->toDateString() }}" @class(['input', 'input-error' => $errors->has('as_of')])>
                    @error('as_of') <p class="label text-error">{{ $message }}</p> @enderror
                </fieldset>
            @endif

            @foreach ([
                [ReportFilter::Customer, 'customer_id', $criteria->customerId],
                [ReportFilter::Product, 'product_id', $criteria->productId],
                [ReportFilter::Material, 'material_id', $criteria->materialId],
                [ReportFilter::Status, 'status', $criteria->status],
                [ReportFilter::GroupBy, 'group_by', $criteria->groupBy],
                [ReportFilter::PaymentMethod, 'payment_method', $criteria->paymentMethod],
                [ReportFilter::TaxType, 'tax_type', $criteria->taxType],
            ] as [$filter, $field, $selected])
                @if ($has($filter))
                    <fieldset class="fieldset">
                        <label class="fieldset-legend" for="{{ $field }}">{{ $filter->label() }}</label>
                        <select id="{{ $field }}" name="{{ $field }}" @class(['select', 'select-error' => $errors->has($field)])>
                            @unless ($filter === ReportFilter::GroupBy)
                                <option value="">{{ __('All') }}</option>
                            @endunless
                            @foreach ($selects[$filter->value] as $value => $label)
                                <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error($field) <p class="label text-error">{{ $message }}</p> @enderror
                    </fieldset>
                @endif
            @endforeach

            @if ($report->supportsYearOverYear())
                <label class="label cursor-pointer gap-2 pb-2">
                    <input type="checkbox" name="compare" value="1" class="checkbox checkbox-primary checkbox-sm" @checked($criteria->compare)>
                    {{ __('Compare with last year (YoY)') }}
                </label>
            @endif

            <div class="flex gap-2 pb-1">
                <button type="submit" class="btn btn-primary">{{ __('Apply') }}</button>
                <a href="{{ route('reports.show', $report->key()) }}" class="btn btn-ghost">{{ __('Reset') }}</a>
            </div>
        </div>
    </form>

    @if ($report->note())
        <div role="alert" class="alert alert-info alert-soft mt-4">{{ $report->note() }}</div>
    @endif

    @if ($comparison)
        <div class="card mt-4 border border-base-300 bg-base-100">
            <div class="card-body gap-2 p-5">
                <h2 class="card-title text-base">
                    {{ __('Year-over-year totals') }}
                    <span class="text-sm font-normal text-muted">{{ __('Compared with :from to :to', ['from' => $previousRange->from->format('d/m/Y'), 'to' => $previousRange->to->format('d/m/Y')]) }}</span>
                </h2>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr><th>{{ __('Total') }}</th><th class="text-right">{{ __('This period') }}</th><th class="text-right">{{ __('Last year') }}</th><th class="text-right">{{ __('Change') }}</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($comparison as $entry)
                                <tr>
                                    <td>{{ $entry['column']->label }}</td>
                                    <td class="text-right">{{ ReportValueFormatter::format($entry['column']->type, $entry['current']) }}</td>
                                    <td class="text-right">{{ ReportValueFormatter::format($entry['column']->type, $entry['previous']) }}</td>
                                    <td class="text-right">{{ $entry['change'] === null ? '—' : ($entry['change'] > 0 ? '+' : '').number_format($entry['change'], 1, ',', '.').'%' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <div class="card mt-4 border border-base-300 bg-base-100">
        <div class="overflow-x-auto">
            <table class="table table-zebra">
                <thead>
                    <tr>
                        @foreach ($report->columns() as $column)
                            <th @class(['text-right' => $column->isNumeric()])>{{ $column->label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            @foreach ($report->columns() as $column)
                                <td @class(['text-right' => $column->isNumeric()])>{{ ReportValueFormatter::format($column->type, $row[$column->key] ?? null) }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($report->columns()) }}" class="py-8 text-center text-muted">{{ __('No data for the selected filters.') }}</td></tr>
                    @endforelse
                </tbody>
                @if ($totals !== [])
                    <tfoot>
                        <tr class="font-bold">
                            @foreach ($report->columns() as $column)
                                <td @class(['text-right' => $column->isNumeric()])>
                                    @if (array_key_exists($column->key, $totals))
                                        {{ ReportValueFormatter::format($column->type, $totals[$column->key]) }}
                                    @elseif ($loop->first)
                                        {{ __('Total') }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    @foreach ($summaries as $summary)
        <div class="card mt-4 border border-base-300 bg-base-100">
            <div class="card-body gap-2 p-5">
                <h2 class="card-title text-base">{{ $summary->title }}</h2>
                <table class="table">
                    <tbody>
                        @foreach ($summary->rows as $label => $value)
                            <tr>
                                <td>{{ $label }}</td>
                                <td class="text-right">{{ ReportValueFormatter::format($summary->type, $value) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach

    <div class="mt-4">{{ $rows->links() }}</div>
</x-layouts.app>
