<?php

namespace App\Domain\Payments\Models;

use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The receipt of one payment (FR-RCT-001 to 003), with a number from the
 * gap-free receipt sequence. What it prints is a snapshot taken when the
 * payment was recorded, so it never changes later (FR-RCT-006). It exists
 * only with its payment (FR-RCT-007).
 *
 * @property int $id
 * @property int $business_id
 * @property int $payment_id
 * @property string $number
 * @property string $order_reference
 * @property ?string $invoice_number
 * @property ?int $invoice_revision_no
 * @property string $customer_name
 * @property bool $part_payment
 * @property int $total_kobo
 * @property int $net_paid_kobo
 * @property int $balance_kobo
 * @property Carbon $created_at
 * @property-read Payment $payment
 */
class Receipt extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id', 'payment_id', 'number', 'order_reference', 'invoice_number', 'invoice_revision_no',
        'customer_name', 'part_payment', 'total_kobo', 'net_paid_kobo', 'balance_kobo',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'invoice_revision_no' => 'integer',
            'part_payment' => 'boolean',
            'total_kobo' => 'integer',
            'net_paid_kobo' => 'integer',
            'balance_kobo' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
