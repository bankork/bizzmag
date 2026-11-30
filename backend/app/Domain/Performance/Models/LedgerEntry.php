<?php

namespace App\Domain\Performance\Models;

use App\Domain\Identity\Models\EmployeeProfile;
use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One contributor's credit on one billed service line (DR-007). Rows are
 * never edited: only the superseded columns are set, once, when the work
 * or the bill changes.
 *
 * @property int $id
 * @property int $business_id
 * @property int $invoice_revision_id
 * @property int $invoice_line_id
 * @property int $execution_id
 * @property int $employee_id
 * @property bool $is_primary
 * @property int $share_bp
 * @property int $allocated_kobo
 * @property int $participated_kobo
 * @property string $business_day
 * @property Carbon $created_at
 * @property ?Carbon $superseded_at
 * @property ?string $superseded_reason
 * @property-read EmployeeProfile $employee
 */
class LedgerEntry extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $table = 'contribution_ledger';

    /**
     * @var list<string>
     */
    public array $mutableColumns = ['superseded_at', 'superseded_reason'];

    protected $fillable = [
        'business_id', 'invoice_revision_id', 'invoice_line_id', 'execution_id', 'employee_id', 'is_primary',
        'share_bp', 'allocated_kobo', 'participated_kobo', 'business_day',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'share_bp' => 'integer',
            'allocated_kobo' => 'integer',
            'participated_kobo' => 'integer',
            'business_day' => 'string',
            'superseded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<EmployeeProfile, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('superseded_at');
    }
}
