<?php

namespace App\Domain\Imports\Actions;

use App\Domain\Catalogue\Actions\SaveCategory;
use App\Domain\Catalogue\Actions\SaveItem;
use App\Domain\Catalogue\Models\CatalogueCategory;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Catalogue\Models\ItemType;
use App\Domain\Customers\Actions\CreateCustomer;
use App\Domain\Imports\Exceptions\ImportFailed;
use App\Domain\Imports\Exceptions\ImportNotReady;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRowResult;
use App\Domain\Imports\Models\ImportStatus;
use App\Domain\Imports\Models\ImportType;
use App\Domain\Imports\Models\RowOutcome;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\DomainError;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Step 2 of an import (FR-IMP-005 to 008): creates every checked row in one
 * transaction, through the same actions as the screens, so each record is
 * validated and audited the usual way. All rows or none: if any row fails,
 * nothing is kept and the import is marked Failed with the row that
 * stopped it.
 *
 * Duplicates: customers are skipped or created, as the owner chooses; a
 * price-list duplicate is always skipped, because names in a category are
 * unique.
 */
final class CommitImport
{
    public function __construct(
        private readonly CreateCustomer $customers,
        private readonly SaveCategory $categories,
        private readonly SaveItem $items,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, int $batchId, bool $createDuplicates): ImportBatch
    {
        try {
            return DB::transaction(fn (): ImportBatch => $this->commit($actor, $batchId, $createDuplicates));
        } catch (ImportNotReady|RecordNotFound $error) {
            throw $error;
        } catch (Throwable $error) {
            $path = ImportBatch::query()->whereKey($batchId)->value('stored_path');
            ImportBatch::query()->whereKey($batchId)->update(['status' => ImportStatus::Failed->value, 'stored_path' => null, 'finished_by' => $actor->id, 'finished_at' => CarbonImmutable::now()]);

            if (is_string($path)) {
                Storage::disk('local')->delete($path);
            }

            throw $error instanceof ImportFailed ? $error : new ImportFailed;
        }
    }

    private function commit(User $actor, int $batchId, bool $createDuplicates): ImportBatch
    {
        $batch = ImportBatch::query()->whereKey($batchId)->lockForUpdate()->first() ?? throw new RecordNotFound;

        if ($batch->status !== ImportStatus::Checked || $batch->invalid_rows > 0) {
            throw new ImportNotReady;
        }

        $created = 0;
        $skipped = 0;

        foreach ($batch->rows()->get() as $row) {
            $create = $row->outcome === RowOutcome::Valid
                || ($row->outcome === RowOutcome::Duplicate && $createDuplicates && $batch->type === ImportType::Customers);

            if (! $create) {
                $row->fill(['outcome' => RowOutcome::Skipped])->save();
                $skipped++;

                continue;
            }

            try {
                $id = $batch->type === ImportType::Customers ? $this->customer($actor, $row) : $this->catalogueItem($row);
            } catch (ValidationException $error) {
                throw new ImportFailed("Nothing was imported. Row {$row->row_no}: ".collect($error->errors())->flatten()->first());
            } catch (DomainError $error) {
                throw new ImportFailed("Nothing was imported. Row {$row->row_no}: ".$error->getMessage());
            }

            $row->fill(['outcome' => RowOutcome::Created, 'created_id' => $id])->save();
            $created++;
        }

        $path = $batch->stored_path;
        $batch->fill([
            'status' => ImportStatus::Imported,
            'created_count' => $created,
            'skipped_count' => $skipped,
            'create_duplicates' => $createDuplicates,
            'finished_by' => $actor->id,
            'finished_at' => CarbonImmutable::now(),
            'stored_path' => null,
        ])->save();

        $this->audit->record(new AuditEntry('import.committed', 'import_batch', $batch->id, after: [
            'type' => $batch->type->value,
            'file' => $batch->original_name,
            'created' => $created,
            'skipped' => $skipped,
            'create_duplicates' => $createDuplicates,
        ], actorId: $actor->id));

        DB::afterCommit(function () use ($path): void {
            if (is_string($path)) {
                Storage::disk('local')->delete($path);
            }
        });

        return $batch;
    }

    private function customer(User $actor, ImportRowResult $row): int
    {
        $values = $row->values;

        return ($this->customers)($actor, [
            'name' => (string) $values['name'],
            'phone' => $values['phone'] ?? null,
            'email' => $values['email'] ?? null,
            'notes' => $values['notes'] ?? null,
        ], confirmDuplicate: true)->id;
    }

    private function catalogueItem(ImportRowResult $row): int
    {
        $values = $row->values;
        $type = ItemType::from((string) $values['type']);
        $category = CatalogueCategory::query()->where('name', $values['category'])->first() ?? $this->categories->create($type, (string) $values['category']);
        $shared = [
            'taxable' => (bool) $values['taxable'],
            'allocation_method' => $values['allocation_method'],
            'primary_share_bp' => $values['primary_share_bp'],
            'quantity_allowed' => $type === ItemType::Product,
        ];

        if ($values['variant'] === null) {
            return $this->items->create(['category_id' => $category->id, 'name' => $values['name'], 'price_kobo' => $values['price_kobo'], 'description' => $values['description']] + $shared)->id;
        }

        $parent = CatalogueItem::query()->where('category_id', $category->id)->whereNull('parent_id')->where('name', $values['name'])->first()
            ?? $this->items->create(['category_id' => $category->id, 'name' => $values['name'], 'has_variants' => true, 'price_kobo' => null, 'description' => $values['description']] + $shared);

        return $this->items->create(['parent_id' => $parent->id, 'name' => $values['variant'], 'price_kobo' => $values['price_kobo']])->id;
    }
}
