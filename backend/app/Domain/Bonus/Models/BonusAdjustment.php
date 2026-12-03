<?php

namespace App\Domain\Bonus\Models;

use App\Domain\Identity\Models\EmployeeProfile;
use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A signed difference carried into a later bonus of the same rule and
 * person (FR-BON-020): a correction to a settled period, or the negative
 * remainder of a bonus that paid ₦0. Only the link columns change: linked
 * when a calculation includes it, consumed when that bonus is paid.
 *
 * @property int $id
 * @property int $business_id
 * @property int $bonus_rule_id
 * @property int $employee_id
 * @property AdjustmentKind $kind
 * @property string $origin_period_start
 * @property string $origin_period_end
 * @property ?int $origin_calculation_id
 * @property int $amount_kobo
 * @property string $reason
 * @property ?int $linked_calculation_id
 * @property ?int $consumed_by_calculation_id
 * @property Carbon $created_at
 * @property-read BonusRule $rule
 * @property-read EmployeeProfile $employee
 * @property-read ?BonusCalculation $linkedCalculation
 * @property-read ?BonusCalculation $consumedBy
 */
class BonusAdjustment extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    public array $mutableColumns = ['linked_calculation_id', 'consumed_by_calculation_id'];

    protected $fillable = [
        'business_id', 'bonus_rule_id', 'employee_id', 'kind', 'origin_period_start', 'origin_period_end',
        'origin_calculation_id', 'amount_kobo', 'reason', 'linked_calculation_id', 'consumed_by_calculation_id',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => AdjustmentKind::class,
            'origin_period_start' => 'string',
            'origin_period_end' => 'string',
            'amount_kobo' => 'integer',
        ];
    }

    /**
     * Not yet paid out and not part of a live calculation.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('consumed_by_calculation_id')->whereNull('linked_calculation_id');
    }

    /**
     * @return BelongsTo<BonusRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(BonusRule::class, 'bonus_rule_id');
    }

    /**
     * @return BelongsTo<EmployeeProfile, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_id');
    }

    /**
     * @return BelongsTo<BonusCalculation, $this>
     */
    public function linkedCalculation(): BelongsTo
    {
        return $this->belongsTo(BonusCalculation::class, 'linked_calculation_id');
    }

    /**
     * @return BelongsTo<BonusCalculation, $this>
     */
    public function consumedBy(): BelongsTo
    {
        return $this->belongsTo(BonusCalculation::class, 'consumed_by_calculation_id');
    }
}
