<?php

namespace App\Domain\Billing\Models;

use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The decision on work recorded against a removed service (R4, FR-REC-003, SRS §6.7).
 *
 * @property int $id
 * @property int $business_id
 * @property int $order_item_id
 * @property int $execution_id
 * @property R4Decision $decision
 * @property string $reason
 * @property int $decided_by
 * @property Carbon $created_at
 */
class ReconciliationDecision extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = ['business_id', 'order_item_id', 'execution_id', 'decision', 'reason', 'decided_by'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['decision' => R4Decision::class];
    }
}
