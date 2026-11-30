<?php

namespace App\Domain\Billing\Models;

use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One invoice per visit (UNIQUE service_order_id), with a number from the
 * gap-free invoice sequence (FR-INV-009). Its content lives in revisions,
 * which never change (FR-INV-006, FR-INV-008).
 *
 * @property int $id
 * @property int $business_id
 * @property int $service_order_id
 * @property string $number
 * @property int $current_revision_no
 * @property InvoiceStatus $status
 * @property ?Carbon $created_at
 * @property-read ServiceOrder $order
 * @property-read Collection<int, InvoiceRevision> $revisions
 * @property-read ?InvoiceRevision $currentRevision
 */
class Invoice extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['business_id', 'service_order_id', 'number', 'current_revision_no', 'status'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'current_revision_no' => 'integer',
            'status' => InvoiceStatus::class,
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
     * @return HasMany<InvoiceRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(InvoiceRevision::class)->orderBy('revision_no');
    }

    /**
     * The revision in force: the newest one, since revisions are only ever
     * added (FR-INV-008).
     *
     * @return HasOne<InvoiceRevision, $this>
     */
    public function currentRevision(): HasOne
    {
        return $this->hasOne(InvoiceRevision::class)->latestOfMany('revision_no');
    }
}
