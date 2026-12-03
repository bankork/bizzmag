<?php

namespace App\Domain\Bonus\Models;

use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The single payout of an approved bonus (FR-BON-012, PRD-7.14-4). Never
 * changed. Not payroll (C-11).
 *
 * @property int $id
 * @property int $business_id
 * @property int $bonus_calculation_id
 * @property int $amount_kobo
 * @property string $paid_on
 * @property PayoutMethod $method
 * @property ?string $reference
 * @property int $paid_by
 * @property Carbon $created_at
 * @property-read User $payer
 */
class BonusPayment extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = ['business_id', 'bonus_calculation_id', 'amount_kobo', 'paid_on', 'method', 'reference', 'paid_by'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['amount_kobo' => 'integer', 'paid_on' => 'string', 'method' => PayoutMethod::class];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
