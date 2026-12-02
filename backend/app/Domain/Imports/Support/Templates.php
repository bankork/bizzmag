<?php

namespace App\Domain\Imports\Support;

use App\Domain\Imports\Models\ImportType;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * The column templates (FR-IMP-002), with an example row, as CSV or XLSX.
 *
 * Customers: name (required), phone, email, notes.
 * Price list: type (service or product), category, name, price in naira
 * (required); variant (for a service with sizes or lengths), taxable (yes or
 * no, yes when empty), split (equal or primary_assistant, services only),
 * primary_share (percent, with primary_assistant) and description.
 */
final class Templates
{
    public const COLUMNS = [
        'customers' => ['name', 'phone', 'email', 'notes'],
        'catalogue' => ['type', 'category', 'name', 'variant', 'price', 'taxable', 'split', 'primary_share', 'description'],
    ];

    public const REQUIRED = [
        'customers' => ['name'],
        'catalogue' => ['type', 'category', 'name', 'price'],
    ];

    private const EXAMPLES = [
        'customers' => [
            ['Funmilayo Adebayo', '0803 555 0142', 'funmi@example.com', 'Prefers knotless, medium'],
            ['Chiamaka Obi', '0812 555 0199', '', ''],
        ],
        'catalogue' => [
            ['service', 'Braids', 'Knotless braids', 'Shoulder length', '25000', 'yes', 'primary_assistant', '60', ''],
            ['service', 'Braids', 'Knotless braids', 'Waist length', '35000', 'yes', 'primary_assistant', '60', ''],
            ['service', 'Hair care', 'Wash and blow-dry', '', '6000', 'yes', 'equal', '', ''],
            ['product', 'Hair products', 'Edge control', '', '5000', 'yes', '', '', '100 ml jar'],
        ],
    ];

    /**
     * @return list<string>
     */
    public static function columns(ImportType $type): array
    {
        return self::COLUMNS[$type->value];
    }

    /**
     * @return list<string>
     */
    public static function required(ImportType $type): array
    {
        return self::REQUIRED[$type->value];
    }

    public function csv(ImportType $type): string
    {
        $handle = fopen('php://temp', 'r+');
        assert($handle !== false);
        fputcsv($handle, self::columns($type), escape: '');

        foreach (self::EXAMPLES[$type->value] as $row) {
            fputcsv($handle, $row, escape: '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Writes the XLSX template to a temporary file and returns its path.
     */
    public function xlsx(ImportType $type): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(self::columns($type)));

        foreach (self::EXAMPLES[$type->value] as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return $path;
    }
}
