<?php

namespace App\Domain\Billing\Models;

use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One live invoice per visit (a unique index on live_order_id, which is
 * empty once voided), with a number from the gap-free invoice sequence
 * (FR-INV-009). Its content lives in revisions, which never change
 * (FR-INV-006, FR-INV-008). A voided invoice keeps its number (FR-INV-015).
 *
 * @property int $id
 * @property int $business_id
 * @property int $service_order_id
 * @property string $number
 * @property int $current_revision_no
 * @property InvoiceStatus $status
 * @property ?Carbon $voided_at
 * @property ?int $voided_by
 * @property ?string $void_reason
 * @property ?Carbon $created_at
 * @property-read ServiceOrder $order
 * @property-read Collection<int, InvoiceRevision> $revisions
 * @property-read ?InvoiceRevision $currentRevision
 * @property-read ?User $voider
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
            'voided_at' => 'datetime',
        ];
    }

    /**
     * Invoices that are not voided: at most one per visit.
     *
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('status', '!=', InvoiceStatus::Voided->value);
    }

    public function isVoided(): bool
    {
        return $this->status === InvoiceStatus::Voided;
    }

    /**
     * The number as printed on a revision: INV-2026-00014, then -R2 and so on (FR-INV-009).
     */
    public function numberFor(int $revisionNo): string
    {
        return $revisionNo > 1 ? $this->number.'-R'.$revisionNo : $this->number;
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
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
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
