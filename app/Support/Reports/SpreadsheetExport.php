<?php

namespace App\Support\Reports;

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
            $writer->addRow(Row::fromValues(array_values($columns)));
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

                $writer->addRow(Row::fromValues($values));
            }

            $writer->close();
        }, $name.'-'.now()->format('Y-m-d').'.'.$format, [
            'Content-Type' => $format === 'csv'
                ? 'text/csv; charset=UTF-8'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
