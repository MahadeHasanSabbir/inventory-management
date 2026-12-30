<?php

namespace App\Support\Reports;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams rows to the browser as an Excel workbook or a CSV file (with a BOM,
 * so Excel reads Bangla correctly). Rows are written as they come, so a lazy
 * collection or cursor exports a long ledger without loading it all.
 */
final class SpreadsheetExport
{
    public const FORMATS = ['xlsx', 'csv'];

    /**
     * @param  string  $name  file name without date or extension, e.g. "sales-report"
     * @param  array<string, string>  $columns  row key => heading, in order
     * @param  iterable<array<string, mixed>>  $rows
     * @param  list<string>  $numeric  keys written as numbers (decimal strings otherwise stay text)
     */
    public static function download(string $name, string $format, array $columns, iterable $rows, array $numeric = []): StreamedResponse
    {
        $format = in_array($format, self::FORMATS, true) ? $format : 'xlsx';

        return response()->streamDownload(function () use ($format, $columns, $rows, $numeric): void {
            $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
            $writer->openToFile('php://output');
            $writer->addRow(self::row(array_values($columns), $format));
            $keys = array_keys($columns);
            $numeric = array_flip($numeric);

            foreach ($rows as $row) {
                $values = [];

                foreach ($keys as $key) {
                    $value = $row[$key] ?? null;
                    $values[] = match (true) {
                        $value === null, $value === '' => null,
                        isset($numeric[$key]) && is_numeric($value) => (float) $value,
                        is_bool($value), is_int($value), is_float($value) => $value,
                        default => (string) $value,
                    };
                }

                $writer->addRow(self::row($values, $format));
            }

            $writer->close();
        }, $name.'-'.now()->format('Y-m-d').'.'.$format, [
            'Content-Type' => $format === 'csv'
                ? 'text/csv; charset=UTF-8'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Text stays text: names typed by users must never run as formulas in the
     * reader's spreadsheet. A workbook marks the cell as text; a CSV has no
     * cell types, so text that would start a formula gets a leading apostrophe.
     *
     * @param  list<bool|float|int|string|null>  $values
     */
    private static function row(array $values, string $format): Row
    {
        return new Row(array_map(static function (bool|float|int|string|null $value) use ($format): Cell {
            if (! is_string($value) || $value === '') {
                return Cell::fromValue($value);
            }

            if ($format === 'csv' && ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
                $value = "'".$value;
            }

            return new StringCell($value, null);
        }, $values));
    }
}
