<?php

namespace App\Domain\Imports\Actions;

use App\Domain\Imports\Exceptions\ImportNotReady;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportStatus;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Throws away a checked file without importing it. The file is deleted;
 * the summary stays in the import history (FR-IMP-007).
 */
final class DiscardImport
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function __invoke(User $actor, int $batchId): ImportBatch
    {
        return DB::transaction(function () use ($actor, $batchId): ImportBatch {
            $batch = ImportBatch::query()->whereKey($batchId)->lockForUpdate()->first() ?? throw new RecordNotFound;

            if ($batch->status !== ImportStatus::Checked) {
                throw new ImportNotReady('Only a file that has been checked and not imported can be discarded.');
            }

            $path = $batch->stored_path;
            $batch->fill(['status' => ImportStatus::Discarded, 'stored_path' => null, 'finished_by' => $actor->id, 'finished_at' => CarbonImmutable::now()])->save();
            $this->audit->record(new AuditEntry('import.discarded', 'import_batch', $batch->id, after: ['file' => $batch->original_name], actorId: $actor->id));

            DB::afterCommit(function () use ($path): void {
                if ($path !== null) {
                    Storage::disk('local')->delete($path);
                }
            });

            return $batch;
        });
    }
}
