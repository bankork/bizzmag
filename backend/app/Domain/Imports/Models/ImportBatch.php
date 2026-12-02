<?php

namespace App\Domain\Imports\Models;

use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One uploaded file and what happened to it (FR-IMP-005, FR-IMP-007): the
 * counts, the duplicate choice and who checked and imported it.
 *
 * @property int $id
 * @property int $business_id
 * @property ImportType $type
 * @property string $original_name
 * @property ?string $stored_path
 * @property ImportStatus $status
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $invalid_rows
 * @property int $duplicate_rows
 * @property int $created_count
 * @property int $skipped_count
 * @property ?bool $create_duplicates
 * @property int $created_by
 * @property ?int $finished_by
 * @property ?Carbon $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $creator
 * @property-read ?User $finisher
 */
class ImportBatch extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id', 'type', 'original_name', 'stored_path', 'status', 'total_rows', 'valid_rows', 'invalid_rows', 'duplicate_rows',
        'created_count', 'skipped_count', 'create_duplicates', 'created_by', 'finished_by', 'finished_at',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => ImportType::class,
            'status' => ImportStatus::class,
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'invalid_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'created_count' => 'integer',
            'skipped_count' => 'integer',
            'create_duplicates' => 'boolean',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function finisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by');
    }

    /**
     * @return HasMany<ImportRowResult, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRowResult::class)->orderBy('row_no');
    }
}
