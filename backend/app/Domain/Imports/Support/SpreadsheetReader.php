<?php

namespace App\Domain\Imports\Support;

use App\Domain\Imports\Exceptions\ImportFileInvalid;
use DateTimeInterface;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Reads the first sheet of a CSV or XLSX file (FR-IMP-001) as text rows,
 * streaming, so a large file never sits in memory at once. Numbers come
 * back as plain text ("25000", not "25000.0"); dates as YYYY-MM-DD; blank
 * rows are skipped.
 */
final class SpreadsheetReader
{
    /**
     * @return \Generator<int, list<string>> Row number in the file => cells.
     */
    public function rows(string $path, string $extension): \Generator
    {
        $reader = match (strtolower($extension)) {
            'csv', 'txt' => new CsvReader,
            'xlsx' => new XlsxReader,
            default => throw new ImportFileInvalid('Upload a CSV or Excel (.xlsx) file.'),
        };

        try {
            $reader->open($path);
        } catch (Throwable) {
            throw new ImportFileInvalid('This file could not be opened. Save it again as CSV or Excel (.xlsx) and upload it.');
        }

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $number = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    $number++;
                    $cells = array_map(fn (mixed $value) => $this->text($value), $row->toArray());

                    if (implode('', $cells) === '') {
                        continue;
                    }

                    yield $number => $cells;
                }

                break;
            }
        } finally {
            $reader->close();
        }
    }

    private function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? 'yes' : 'no',
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => (string) (int) $value,
            is_scalar($value) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $value) ?? ''),
            default => '',
        };
    }
}
