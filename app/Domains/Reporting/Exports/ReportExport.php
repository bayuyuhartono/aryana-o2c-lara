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
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Streams a report to Excel: title block, filter lines, header row, data rows and an optional total row.
 * Rupiah, integer and percent cells are numbers with number formats, dates are real Excel dates.
 */
/**
 * WithStrictNullComparison matters: without it PhpSpreadsheet treats 0 like null and leaves the cell empty.
 */
class ReportExport implements FromGenerator, ShouldAutoSize, WithColumnFormatting, WithEvents, WithStrictNullComparison
{
    use Exportable;

    private int $nextRow = 1;

    /**
     * @var array<int, ColumnType>
     */
    private array $summaryFormats = [];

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
        $this->nextRow = 2;

        foreach ($this->summaryLines as $line) {
            yield [$line];
            $this->nextRow++;
        }

        if ($this->report->note() !== null) {
            yield [$this->report->note()];
            $this->nextRow++;
        }

        yield [null];
        yield array_map(fn ($column): string => $column->label, $this->report->columns());
        $this->nextRow += 2;

        foreach ($this->report->rows($this->criteria) as $row) {
            yield $this->cells($row);
            $this->nextRow++;
        }

        $totals = $this->report->totals($this->criteria);

        if ($totals !== []) {
            $first = $this->report->columns()[0]->key;
            yield $this->cells([$first => __('Total')] + $totals, labelFirstColumn: true);
            $this->nextRow++;
        }

        foreach ($this->report->summaries($this->criteria) as $summary) {
            yield [null];
            yield [$summary->title];
            $this->nextRow += 2;

            foreach ($summary->rows as $label => $value) {
                $this->summaryFormats[$this->nextRow++] = $summary->type;

                yield [$label, $this->scalar($summary->type, $value)];
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        $formats = [];

        foreach ($this->report->columns() as $index => $column) {
            $format = $this->formatFor($column->type);

            if ($format !== null) {
                $formats[Coordinate::stringFromColumnIndex($index + 1)] = $format;
            }
        }

        return $formats;
    }

    /**
     * Summary values are numbers or dates in column B; give each cell the number format of its type.
     *
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                foreach ($this->summaryFormats as $row => $type) {
                    $format = $this->formatFor($type);

                    if ($format !== null) {
                        $event->sheet->getDelegate()->getStyle('B'.$row)->getNumberFormat()->setFormatCode($format);
                    }
                }
            },
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<mixed>
     */
    private function cells(array $row, bool $labelFirstColumn = false): array
    {
        $cells = [];

        foreach ($this->report->columns() as $index => $column) {
            $value = $row[$column->key] ?? null;

            $cells[] = $labelFirstColumn && $index === 0 ? (string) $value : $this->scalar($column->type, $value);
        }

        return $cells;
    }

    private function scalar(ColumnType $type, mixed $value): mixed
    {
        return match (true) {
            $value === null || $value === '' => null,
            $type === ColumnType::Date => Date::PHPToExcel(ReportValueFormatter::toDate($value)),
            $type === ColumnType::Percent => (float) $value / 100,
            $type === ColumnType::Decimal => (float) $value,
            $type === ColumnType::Rupiah, $type === ColumnType::Integer => is_numeric($value) ? $value + 0 : $value,
            default => (string) $value,
        };
    }

    private function formatFor(ColumnType $type): ?string
    {
        return match ($type) {
            ColumnType::Rupiah, ColumnType::Integer => '#,##0',
            ColumnType::Decimal => '#,##0.####',
            ColumnType::Percent => '0.0%',
            ColumnType::Date => NumberFormat::FORMAT_DATE_DDMMYYYY,
            ColumnType::Text => null,
        };
    }
}
