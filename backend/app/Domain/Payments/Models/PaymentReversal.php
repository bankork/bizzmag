<?php

namespace App\Domain\Payments\Models;

use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cancels the effect of one payment in full (FR-REF-001). At most one per
 * payment: UNIQUE(payment_id) (§7.6.5). The payment itself is kept.
 *
 * @property int $id
 * @property int $business_id
 * @property int $payment_id
 * @property ReversalKind $kind
 * @property string $reason
 * @property int $created_by
 * @property string $business_day
 * @property Carbon $created_at
 * @property-read User $creator
 * @property-read Payment $payment
 */
class PaymentReversal extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = ['business_id', 'payment_id', 'kind', 'reason', 'created_by', 'business_day'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['kind' => ReversalKind::class, 'business_day' => 'string'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
