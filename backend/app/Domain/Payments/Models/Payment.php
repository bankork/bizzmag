<?php

namespace App\Domain\Payments\Models;

use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Money received for a visit (FR-PAY-001, FR-PAY-010). Never changed or
 * deleted (FR-PAY-011): a reversal, a transfer check and a refund are rows
 * of their own.
 *
 * @property int $id
 * @property int $business_id
 * @property int $service_order_id
 * @property PaymentMethod $method
 * @property int $amount_kobo
 * @property ?string $external_reference
 * @property int $recorded_by
 * @property Carbon $recorded_at
 * @property string $business_day
 * @property Carbon $created_at
 * @property-read ServiceOrder $order
 * @property-read User $recorder
 * @property-read ?Receipt $receipt
 * @property-read ?PaymentReversal $reversal
 * @property-read ?PaymentProof $proof
 * @property-read ?TransferVerification $latestVerification
 */
class Payment extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = ['business_id', 'service_order_id', 'method', 'amount_kobo', 'external_reference', 'recorded_by', 'recorded_at', 'business_day'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount_kobo' => 'integer',
            'recorded_at' => 'datetime',
            'business_day' => 'string',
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
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return HasOne<Receipt, $this>
     */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    /**
     * @return HasOne<PaymentProof, $this>
     */
    public function proof(): HasOne
    {
        return $this->hasOne(PaymentProof::class);
    }

    /**
     * @return HasOne<PaymentReversal, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(PaymentReversal::class);
    }

    /**
     * @return HasOne<TransferVerification, $this>
     */
    public function latestVerification(): HasOne
    {
        return $this->hasOne(TransferVerification::class)->latestOfMany();
    }

    public function isReversed(): bool
    {
        return $this->reversal !== null;
    }

    /**
     * Null for cash and POS, which need no check.
     */
    public function transferStatus(): ?TransferStatus
    {
        if ($this->method !== PaymentMethod::Transfer) {
            return null;
        }

        return $this->latestVerification->status ?? TransferStatus::Unverified;
    }
}
