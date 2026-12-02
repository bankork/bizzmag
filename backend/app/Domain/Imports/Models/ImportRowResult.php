<?php

namespace App\Domain\Imports\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row of an uploaded file: its number in the file, what it holds after
 * cleaning, its errors (field → messages) and what became of it.
 *
 * @property int $id
 * @property int $import_batch_id
 * @property int $row_no
 * @property RowOutcome $outcome
 * @property ?array<string, list<string>> $errors
 * @property array<string, mixed> $values
 * @property ?string $duplicate_of
 * @property ?int $created_id
 */
class ImportRowResult extends Model
{
    public $timestamps = false;

    protected $fillable = ['import_batch_id', 'row_no', 'outcome', 'errors', 'values', 'duplicate_of', 'created_id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['outcome' => RowOutcome::class, 'errors' => 'array', 'values' => 'array', 'row_no' => 'integer', 'created_id' => 'integer'];
    }
}
