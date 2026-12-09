<?php

namespace App\Domains\Reporting\Exports;

use App\Domains\Reporting\Enums\ColumnType;
use App\Domains\Reporting\Reports\Contracts\Report;
use App\Domains\Reporting\Support\ReportCriteria;
use App\Domains\Reporting\Support\ReportValueFormatter;
use Generator;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Streams a report to Excel: title block, filter lines, header row, data rows and an optional total row.
 * Rupiah, integer and percent cells are numbers with number formats, dates are real Excel dates.
 */
class ReportExport implements FromGenerator, ShouldAutoSize, WithColumnFormatting
{
    use Exportable;

    /**
     * @param  list<string>  $summaryLines
     */
    public function __construct(
        private readonly Report $report,
        private readonly ReportCriteria $criteria,
        private readonly array $summaryLines,
    ) {}

    public function generator(): Generator
    {
        yield [$this->report->title()];

        foreach ($this->summaryLines as $line) {
            yield [$line];
        }

        if ($this->report->note() !== null) {
            yield [$this->report->note()];
        }

        yield [];
        yield array_map(fn ($column): string => $column->label, $this->report->columns());

        foreach ($this->report->rows($this->criteria) as $row) {
            yield $this->cells($row);
        }

        $totals = $this->report->totals($this->criteria);

        if ($totals !== []) {
            $first = $this->report->columns()[0]->key;
            yield $this->cells([$first => __('Total')] + $totals);
        }
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        $formats = [];

        foreach ($this->report->columns() as $index => $column) {
            $format = match ($column->type) {
                ColumnType::Rupiah, ColumnType::Integer => '#,##0',
                ColumnType::Percent => '0.0%',
                ColumnType::Date => NumberFormat::FORMAT_DATE_DDMMYYYY,
                ColumnType::Text => null,
            };

            if ($format !== null) {
                $formats[Coordinate::stringFromColumnIndex($index + 1)] = $format;
            }
        }

        return $formats;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<mixed>
     */
    private function cells(array $row): array
    {
        $cells = [];

        foreach ($this->report->columns() as $column) {
            $value = $row[$column->key] ?? null;

            $cells[] = match (true) {
                $value === null || $value === '' => null,
                $column->type === ColumnType::Date => Date::PHPToExcel(ReportValueFormatter::toDate($value)),
                $column->type === ColumnType::Percent => (float) $value / 100,
                $column->type === ColumnType::Rupiah, $column->type === ColumnType::Integer => is_numeric($value) ? $value + 0 : $value,
                default => (string) $value,
            };
        }

        return $cells;
    }
}
