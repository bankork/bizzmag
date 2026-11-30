<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Calculators\DiscountInput;
use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A discount on one line, or on the whole bill when order_item_id is null
 * (FR-DIS-001 to 005). At most one is active per line and one for the bill
 * (P4 Q2); the database enforces it with the unique active_scope_key. A
 * replaced or removed discount stays on record.
 *
 * @property int $id
 * @property int $business_id
 * @property int $service_order_id
 * @property ?int $order_item_id
 * @property DiscountKind $kind
 * @property ?int $value_kobo
 * @property ?int $value_bp
 * @property string $reason
 * @property DiscountStatus $status
 * @property int $applied_by
 * @property ?int $approval_request_id
 * @property ?int $approved_by
 * @property ?int $removed_by
 * @property ?Carbon $removed_at
 * @property ?string $removed_reason
 * @property ?Carbon $created_at
 * @property-read ?OrderItem $item
 * @property-read User $applier
 * @property-read ?User $approver
 * @property-read ?ApprovalRequest $approvalRequest
 */
class Discount extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id', 'service_order_id', 'order_item_id', 'kind', 'value_kobo', 'value_bp', 'reason', 'status',
        'applied_by', 'approval_request_id', 'approved_by',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => DiscountKind::class,
            'value_kobo' => 'integer',
            'value_bp' => 'integer',
            'status' => DiscountStatus::class,
            'removed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function applier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<ApprovalRequest, $this>
     */
    public function approvalRequest(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class);
    }

    public function isForWholeBill(): bool
    {
        return $this->order_item_id === null;
    }

    public function input(): DiscountInput
    {
        return $this->kind === DiscountKind::Fixed
            ? DiscountInput::fixed((int) $this->value_kobo)
            : DiscountInput::percent((int) $this->value_bp);
    }

    /**
     * @return array{kind: string, value: int}
     */
    public function value(): array
    {
        return ['kind' => $this->kind->value, 'value' => (int) ($this->kind === DiscountKind::Fixed ? $this->value_kobo : $this->value_bp)];
    }
}
