<?php

namespace App\Domain\Closing\Models;

use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One step in a closing's life: submitted, returned (with the reason),
 * approved, reopened (with the reason). Never changed.
 *
 * @property int $id
 * @property int $business_id
 * @property int $cashier_closing_id
 * @property ClosingEventKind $kind
 * @property ?string $reason
 * @property bool $sod_exempt
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read User $creator
 */
class ClosingEvent extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = ['business_id', 'cashier_closing_id', 'kind', 'reason', 'sod_exempt', 'created_by'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['kind' => ClosingEventKind::class, 'sod_exempt' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
