<?php

namespace App\Domain\Payments\Models;

use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One decision on a bank transfer: Verified or Rejected (FR-PAY-013). The
 * latest row wins, which keeps the payment row unchanged (SRS §6.6).
 *
 * @property int $id
 * @property int $business_id
 * @property int $payment_id
 * @property TransferStatus $status
 * @property ?string $reason
 * @property int $decided_by
 * @property Carbon $created_at
 * @property-read User $decider
 * @property-read Payment $payment
 */
class TransferVerification extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = ['business_id', 'payment_id', 'status', 'reason', 'decided_by'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['status' => TransferStatus::class];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
