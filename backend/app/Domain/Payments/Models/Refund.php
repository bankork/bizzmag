<?php

namespace App\Domain\Payments\Models;

use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money given back on a visit, in full or in part, with the method used
 * (FR-REF-001). Never more than the net paid (FR-REF-007). It does not
 * change staff credit (FR-REF-009).
 *
 * @property int $id
 * @property int $business_id
 * @property int $service_order_id
 * @property ?int $invoice_id
 * @property PaymentMethod $method
 * @property int $amount_kobo
 * @property string $reason
 * @property int $created_by
 * @property string $business_day
 * @property Carbon $created_at
 * @property-read User $creator
 * @property-read ServiceOrder $order
 */
class Refund extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = ['business_id', 'service_order_id', 'invoice_id', 'method', 'amount_kobo', 'reason', 'created_by', 'business_day'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'amount_kobo' => 'integer', 'business_day' => 'string'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }
}
