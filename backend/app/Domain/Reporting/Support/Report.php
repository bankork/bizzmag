<?php

namespace App\Domain\Reporting\Support;

/**
 * A report as a table: columns (key, label, kind: money, number, text or
 * date), rows keyed by column, and totals for the money and number columns.
 * The same object becomes JSON for the screen and CSV for download.
 */
final readonly class Report
{
    /**
     * @param  list<array{key: string, label: string, kind: string}>  $columns
     * @param  list<array<string, int|string|null>>  $rows
     * @param  array<string, int>  $totals
     */
    public function __construct(
        public string $name,
        public string $title,
        public Period $period,
        public array $columns,
        public array $rows,
        public array $totals,
    ) {}

    /**
     * @param  list<array{key: string, label: string, kind: string}>  $columns
     * @param  list<array<string, int|string|null>>  $rows
     */
    public static function make(string $name, string $title, Period $period, array $columns, array $rows): self
    {
        $totals = [];

        foreach ($columns as $column) {
            if (in_array($column['kind'], ['money', 'number'], true)) {
                $totals[$column['key']] = array_sum(array_map(fn (array $row) => (int) ($row[$column['key']] ?? 0), $rows));
            }
        }

        return new self($name, $title, $period, $columns, $rows, $totals);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'title' => $this->title,
            'period' => $this->period->toArray(),
            'columns' => $this->columns,
            'rows' => $this->rows,
            'totals' => $this->totals,
        ];
    }
}
