<?php

namespace App\Domain\Billing\Models;

use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tax\TaxMode;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The totals and tax setting of one version of an invoice (SRS §7.6.8).
 * Written once, never changed (FR-INV-008, FR-TAX-005).
 *
 * @property int $id
 * @property int $business_id
 * @property int $invoice_id
 * @property int $revision_no
 * @property int $subtotal_kobo
 * @property int $line_discount_kobo
 * @property int $invoice_discount_kobo
 * @property ?string $invoice_discount_kind
 * @property ?int $invoice_discount_value
 * @property int $tax_kobo
 * @property int $net_kobo
 * @property int $total_kobo
 * @property bool $tax_enabled
 * @property string $tax_name
 * @property int $tax_rate_bp
 * @property TaxMode $tax_mode
 * @property ?string $reason
 * @property ?array<string, mixed> $change_set
 * @property ?int $refund_id
 * @property int $created_by
 * @property string $business_day
 * @property Carbon $created_at
 * @property-read Invoice $invoice
 * @property-read User $creator
 * @property-read Collection<int, InvoiceLine> $lines
 */
class InvoiceRevision extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id', 'invoice_id', 'revision_no', 'subtotal_kobo', 'line_discount_kobo', 'invoice_discount_kobo',
        'invoice_discount_kind', 'invoice_discount_value', 'tax_kobo', 'net_kobo', 'total_kobo', 'tax_enabled',
        'tax_name', 'tax_rate_bp', 'tax_mode', 'reason', 'change_set', 'refund_id', 'created_by', 'business_day',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'revision_no' => 'integer',
            'subtotal_kobo' => 'integer',
            'line_discount_kobo' => 'integer',
            'invoice_discount_kobo' => 'integer',
            'invoice_discount_value' => 'integer',
            'tax_kobo' => 'integer',
            'net_kobo' => 'integer',
            'total_kobo' => 'integer',
            'tax_enabled' => 'boolean',
            'tax_rate_bp' => 'integer',
            'tax_mode' => TaxMode::class,
            'business_day' => 'string',
            'change_set' => 'array',
            'refund_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position');
    }
}
