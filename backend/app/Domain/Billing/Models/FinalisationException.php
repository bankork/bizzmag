<?php

namespace App\Domain\Billing\Models;

use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A bill finalised although blocking problems existed (FR-INV-014, R9).
 * Records exactly which problems there were at that moment.
 *
 * @property int $id
 * @property int $business_id
 * @property int $service_order_id
 * @property int $invoice_id
 * @property string $reason
 * @property list<array{code: string, order_item_id: ?int, execution_id: ?int, item_name: ?string}> $discrepancies
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read User $creator
 */
class FinalisationException extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = ['business_id', 'service_order_id', 'invoice_id', 'reason', 'discrepancies', 'created_by'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['discrepancies' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
