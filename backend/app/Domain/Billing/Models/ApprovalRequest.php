<?php

namespace App\Domain\Billing\Models;

use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A request for a second person's approval (FR-ADD-008, SRS §6.4). In P4
 * the only subject is an over-limit discount.
 *
 * @property int $id
 * @property int $business_id
 * @property int $service_order_id
 * @property string $subject_type
 * @property int $subject_id
 * @property ApprovalStatus $status
 * @property int $requested_by
 * @property ?int $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $decision_reason
 * @property ?Carbon $created_at
 * @property-read ServiceOrder $order
 * @property-read User $requester
 */
class ApprovalRequest extends Model
{
    use BelongsToBusiness;

    public const DISCOUNT = 'discount';

    protected $fillable = ['business_id', 'service_order_id', 'subject_type', 'subject_id', 'status', 'requested_by'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'status' => ApprovalStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
