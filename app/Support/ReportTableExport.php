<?php

namespace App\Support;

use DateTimeInterface;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * One report table as an Excel sheet. Text is always written as text, so a value starting with "=" is never run as a
 * formula; amounts and dates stay real numbers and dates that can be summed and sorted.
 */
class ReportTableExport extends StringValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithFreezePane, WithHeadings, WithStrictNullComparison, WithStyles, WithTitle
{
    /**
     * @param  array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}  $table
     */
    public function __construct(private array $table)
    {
        $this->setNumericConversion(false);
        $this->setNullConversion(false);
    }

    public function array(): array
    {
        return array_map(fn (array $row): array => array_map(
            fn (mixed $value): mixed => match (true) {
                $value instanceof DateTimeInterface => Date::PHPToExcel($value),
                $value instanceof ReportCell => $value->value,
                default => $value,
            },
            $row
        ), $this->table['rows']);
    }

    public function headings(): array
    {
        return array_column($this->table['columns'], 'label');
    }

    public function title(): string
    {
        return $this->table['title'];
    }

    public function freezePane(): string
    {
        return 'A2';
    }

    public function columnFormats(): array
    {
        $formats = [];
        foreach ($this->table['columns'] as $index => $column) {
            $format = match ($column['type']) {
                'date' => 'dd mmm yyyy',
                'money', 'amount', 'money_in', 'money_out', 'balance' => '#,##0.00',
                default => null,
            };
            if ($format !== null) {
                $formats[Coordinate::stringFromColumnIndex($index + 1)] = $format;
            }
        }

        return $formats;
    }

    public function styles(Worksheet $sheet): ?array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
