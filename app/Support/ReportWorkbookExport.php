<?php

namespace App\Support;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * A report as an Excel workbook: one sheet per table.
 */
class ReportWorkbookExport implements Export, WithMultipleSheets
{
    /**
     * @param  list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>  $tables
     */
    public function __construct(private array $tables) {}

    public function sheets(): array
    {
        return array_map(fn (array $table): ReportTableExport => new ReportTableExport($table), $this->tables);
    }
}
