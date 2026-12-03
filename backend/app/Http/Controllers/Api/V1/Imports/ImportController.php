<?php

namespace App\Http\Controllers\Api\V1\Imports;

use App\Domain\Imports\Actions\CheckImport;
use App\Domain\Imports\Actions\CommitImport;
use App\Domain\Imports\Actions\DiscardImport;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRowResult;
use App\Domain\Imports\Models\ImportType;
use App\Domain\Imports\Models\RowOutcome;
use App\Domain\Imports\Support\Templates;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Imports\UploadImportRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Data imports (SRS §4.21), owner only (import.run): templates, upload and
 * check, results with row errors and duplicates, import or discard, and the
 * import history.
 */
class ImportController extends Controller
{
    use Paginates;

    public function template(Request $request, string $type, Templates $templates): Response|BinaryFileResponse
    {
        $format = $request->validate(['format' => ['nullable', Rule::in(['csv', 'xlsx'])]])['format'] ?? 'csv';
        $importType = ImportType::from($type);
        $name = ($importType === ImportType::Customers ? 'customers' : 'price-list').'-template.'.$format;

        if ($format === 'xlsx') {
            return response()->download($templates->xlsx($importType), $name, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend();
        }

        return response($templates->csv($importType), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $page = $this->pageOf(ImportBatch::query()->with(['creator', 'finisher'])->orderByDesc('id'), $request);

        return ApiResponse::success(collect($page->items())->map(fn (ImportBatch $batch) => $this->batch($batch))->values()->all(), $this->pageMeta($page));
    }

    public function store(UploadImportRequest $request, CheckImport $check, CurrentBusiness $business): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $batch = $check($this->user($request), $business->require(), $request->importType(), $file);

        return ApiResponse::success($this->batch($batch->load(['creator', 'finisher'])), status: 201);
    }

    public function show(int $import): JsonResponse
    {
        return ApiResponse::success($this->batch($this->find($import)));
    }

    public function rows(Request $request, int $import): JsonResponse
    {
        $filters = $request->validate(['filter.outcome' => ['nullable', Rule::enum(RowOutcome::class)]]);
        $batch = $this->find($import);
        $rows = ImportRowResult::query()->where('import_batch_id', $batch->id)
            ->when($filters['filter']['outcome'] ?? null, fn ($query, $outcome) => $query->where('outcome', $outcome))
            ->orderByRaw("CASE outcome WHEN 'invalid' THEN 0 WHEN 'duplicate' THEN 1 ELSE 2 END")->orderBy('row_no');
        $page = $this->pageOf($rows, $request, 50);

        return ApiResponse::success(collect($page->items())->map(fn (ImportRowResult $row) => [
            'row_no' => $row->row_no,
            'outcome' => $row->outcome->value,
            'errors' => $row->errors ?? (object) [],
            'values' => $row->values,
            'duplicate_of' => $row->duplicate_of,
            'created_id' => $row->created_id,
        ])->values()->all(), $this->pageMeta($page));
    }

    public function commit(Request $request, int $import, CommitImport $commit): JsonResponse
    {
        $choice = $request->validate(['create_duplicates' => ['sometimes', 'boolean']]);
        $batch = $commit($this->user($request), $this->find($import)->id, (bool) ($choice['create_duplicates'] ?? false));

        return ApiResponse::success($this->batch($batch->load(['creator', 'finisher'])));
    }

    public function discard(Request $request, int $import, DiscardImport $discard): JsonResponse
    {
        $batch = $discard($this->user($request), $this->find($import)->id);

        return ApiResponse::success($this->batch($batch->load(['creator', 'finisher'])));
    }

    /**
     * @return array<string, mixed>
     */
    private function batch(ImportBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'type' => $batch->type->value,
            'type_label' => $batch->type->label(),
            'file_name' => $batch->original_name,
            'status' => $batch->status->value,
            'total_rows' => $batch->total_rows,
            'valid_rows' => $batch->valid_rows,
            'invalid_rows' => $batch->invalid_rows,
            'duplicate_rows' => $batch->duplicate_rows,
            'created_count' => $batch->created_count,
            'skipped_count' => $batch->skipped_count,
            'create_duplicates' => $batch->create_duplicates,
            'checked_by' => $batch->creator->name,
            'checked_at' => $batch->created_at->toIso8601String(),
            'finished_by' => $batch->finisher?->name,
            'finished_at' => $batch->finished_at?->toIso8601String(),
        ];
    }

    private function find(int $id): ImportBatch
    {
        return ImportBatch::query()->with(['creator', 'finisher'])->whereKey($id)->first() ?? throw new RecordNotFound;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
