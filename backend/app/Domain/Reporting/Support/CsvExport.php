<?php

namespace App\Domain\Reporting\Support;

/**
 * A report as CSV (UTF-8 with a byte-order mark, so Excel shows ₦ correctly).
 * Money is written in naira with two decimals. A cell that starts with =, +,
 * -, @, a tab or a carriage return is prefixed with an apostrophe, so a
 * spreadsheet never runs it as a formula (CSV injection). Negative amounts
 * are numbers, not text, and are left alone.
 */
final class CsvExport
{
    public static function of(Report $report): string
    {
        $handle = fopen('php://temp', 'r+');
        assert($handle !== false);
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_map(fn (array $column) => self::cell($column['label']), $report->columns), escape: '');

        foreach ($report->rows as $row) {
            fputcsv($handle, array_map(fn (array $column) => self::value($row[$column['key']] ?? null, $column['kind']), $report->columns), escape: '');
        }

        $totals = [];

        foreach ($report->columns as $index => $column) {
            $totals[] = $index === 0 ? 'Total' : (array_key_exists($column['key'], $report->totals) ? self::value($report->totals[$column['key']], $column['kind']) : '');
        }

        fputcsv($handle, $totals, escape: '');
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private static function value(int|string|null $value, string $kind): string
    {
        if ($value === null) {
            return '';
        }

        return match ($kind) {
            'money' => number_format(((int) $value) / 100, 2, '.', ''),
            'number' => (string) (int) $value,
            default => self::cell((string) $value),
        };
    }

    public static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
