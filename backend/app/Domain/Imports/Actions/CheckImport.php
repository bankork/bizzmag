<?php

namespace App\Domain\Imports\Actions;

use App\Domain\Imports\Exceptions\ImportFileInvalid;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRowResult;
use App\Domain\Imports\Models\ImportStatus;
use App\Domain\Imports\Models\ImportType;
use App\Domain\Imports\Models\RowOutcome;
use App\Domain\Imports\Support\CatalogueRows;
use App\Domain\Imports\Support\CustomerRows;
use App\Domain\Imports\Support\SpreadsheetReader;
use App\Domain\Imports\Support\Templates;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Step 1 of an import (FR-IMP-003 to 006): keeps the uploaded file outside
 * the web root, reads it against the template, checks every row and flags
 * duplicates, and records the result. Nothing is created yet; the owner
 * looks at the check and then imports or discards it.
 */
final class CheckImport
{
    public const MAX_ROWS = 5000;

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, int $businessId, ImportType $type, UploadedFile $file): ImportBatch
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = Storage::disk('local')->putFileAs("imports/{$businessId}", $file, Str::uuid()->toString().'.'.$extension);

        if ($path === false) {
            throw new ImportFileInvalid('The file could not be stored. Try again.');
        }

        try {
            $checked = $this->checkRows($type, Storage::disk('local')->path($path), $extension);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);

            throw $error;
        }

        return DB::transaction(function () use ($actor, $type, $file, $path, $checked): ImportBatch {
            $counts = array_count_values(array_map(fn (array $row) => $row['outcome']->value, $checked));
            $batch = ImportBatch::query()->create([
                'type' => $type,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
                'stored_path' => $path,
                'status' => ImportStatus::Checked,
                'total_rows' => count($checked),
                'valid_rows' => $counts[RowOutcome::Valid->value] ?? 0,
                'invalid_rows' => $counts[RowOutcome::Invalid->value] ?? 0,
                'duplicate_rows' => $counts[RowOutcome::Duplicate->value] ?? 0,
                'created_by' => $actor->id,
            ]);

            foreach (array_chunk($checked, 500) as $chunk) {
                ImportRowResult::query()->insert(array_map(fn (array $row) => [
                    'import_batch_id' => $batch->id,
                    'row_no' => $row['row_no'],
                    'outcome' => $row['outcome']->value,
                    'errors' => $row['errors'] === [] ? null : json_encode($row['errors'], JSON_THROW_ON_ERROR),
                    'values' => json_encode($row['values'], JSON_THROW_ON_ERROR),
                    'duplicate_of' => $row['duplicate_of'] === null ? null : mb_substr($row['duplicate_of'], 0, 200),
                ], $chunk));
            }

            $this->audit->record(new AuditEntry('import.checked', 'import_batch', $batch->id, after: [
                'type' => $type->value,
                'file' => $batch->original_name,
                'rows' => $batch->total_rows,
                'invalid' => $batch->invalid_rows,
                'duplicates' => $batch->duplicate_rows,
            ], actorId: $actor->id));

            return $batch;
        });
    }

    /**
     * @return list<array{row_no: int, outcome: RowOutcome, errors: array<string, list<string>>, values: array<string, mixed>, duplicate_of: ?string}>
     */
    private function checkRows(ImportType $type, string $path, string $extension): array
    {
        $columns = null;
        $rules = $type === ImportType::Customers ? new CustomerRows : new CatalogueRows;
        $checked = [];

        foreach ($this->reader->rows($path, $extension) as $rowNo => $cells) {
            if ($columns === null) {
                $columns = $this->header($type, $cells);

                continue;
            }

            if (count($checked) >= self::MAX_ROWS) {
                throw new ImportFileInvalid('This file has more than '.number_format(self::MAX_ROWS).' rows. Split it into smaller files.');
            }

            $row = [];

            foreach (Templates::columns($type) as $column) {
                $index = $columns[$column] ?? null;
                $row[$column] = $index === null ? '' : trim($cells[$index] ?? '');
            }

            $result = $rules->check($row, $rowNo);
            $checked[] = [
                'row_no' => $rowNo,
                'outcome' => ! $result->isValid() ? RowOutcome::Invalid : ($result->duplicateOf !== null ? RowOutcome::Duplicate : RowOutcome::Valid),
                'errors' => $result->errors,
                'values' => $result->values,
                'duplicate_of' => $result->duplicateOf,
            ];
        }

        if ($columns === null || $checked === []) {
            throw new ImportFileInvalid('This file has no rows to import under the column names.');
        }

        return $checked;
    }

    /**
     * Column name => position. Names are matched without regard to case or spaces.
     *
     * @param  list<string>  $cells
     * @return array<string, int>
     */
    private function header(ImportType $type, array $cells): array
    {
        $columns = [];
        $unknown = [];

        foreach ($cells as $index => $cell) {
            $name = str_replace(' ', '_', mb_strtolower(trim($cell)));

            if ($name === '') {
                continue;
            }

            in_array($name, Templates::columns($type), true) ? $columns[$name] = $index : $unknown[] = $cell;
        }

        $missing = array_diff(Templates::required($type), array_keys($columns));

        if ($missing !== [] || $unknown !== []) {
            throw new ImportFileInvalid(trim(
                ($missing === [] ? '' : 'Missing column(s): '.implode(', ', $missing).'. ')
                .($unknown === [] ? '' : 'Unknown column(s): '.implode(', ', $unknown).'. ')
                .'Use the '.$type->label().' template.'
            ));
        }

        return $columns;
    }
}
