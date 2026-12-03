<?php

namespace App\Domain\Bonus\Models;

use App\Domain\Identity\Models\EmployeeProfile;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One person's bonus for one rule and period (FR-BON-008 to 014). The
 * figures are written once by the calculation; afterwards only the status
 * and who did what change.
 *
 * @property int $id
 * @property int $business_id
 * @property int $bonus_run_id
 * @property int $bonus_rule_id
 * @property int $bonus_rule_version_id
 * @property int $employee_id
 * @property string $period_start
 * @property string $period_end
 * @property int $basis_value
 * @property int $formula_kobo
 * @property int $adjustments_kobo
 * @property int $payable_kobo
 * @property int $carry_forward_kobo
 * @property array<string, mixed> $breakdown
 * @property BonusStatus $status
 * @property int $calculated_by
 * @property Carbon $calculated_at
 * @property ?Carbon $inputs_changed_at
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property bool $approval_sod_exempt
 * @property ?int $voided_by
 * @property ?Carbon $voided_at
 * @property ?string $void_reason
 * @property ?int $paid_by
 * @property ?Carbon $paid_at
 * @property-read BonusRun $run
 * @property-read BonusRule $rule
 * @property-read BonusRuleVersion $version
 * @property-read EmployeeProfile $employee
 * @property-read ?User $approver
 * @property-read ?User $voider
 * @property-read ?BonusPayment $payment
 * @property-read Collection<int, BonusCalculationInput> $inputs
 * @property-read Collection<int, BonusAdjustment> $linkedAdjustments
 */
class BonusCalculation extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id', 'bonus_run_id', 'bonus_rule_id', 'bonus_rule_version_id', 'employee_id', 'period_start', 'period_end',
        'basis_value', 'formula_kobo', 'adjustments_kobo', 'payable_kobo', 'carry_forward_kobo', 'breakdown', 'status',
        'calculated_by', 'calculated_at', 'inputs_changed_at', 'approved_by', 'approved_at', 'approval_sod_exempt',
        'voided_by', 'voided_at', 'void_reason', 'paid_by', 'paid_at',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'string',
            'period_end' => 'string',
            'basis_value' => 'integer',
            'formula_kobo' => 'integer',
            'adjustments_kobo' => 'integer',
            'payable_kobo' => 'integer',
            'carry_forward_kobo' => 'integer',
            'breakdown' => 'array',
            'status' => BonusStatus::class,
            'calculated_at' => 'datetime',
            'inputs_changed_at' => 'datetime',
            'approved_at' => 'datetime',
            'approval_sod_exempt' => 'boolean',
            'voided_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<BonusRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(BonusRun::class, 'bonus_run_id');
    }

    /**
     * @return BelongsTo<BonusRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(BonusRule::class, 'bonus_rule_id');
    }

    /**
     * @return BelongsTo<BonusRuleVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(BonusRuleVersion::class, 'bonus_rule_version_id');
    }

    /**
     * @return BelongsTo<EmployeeProfile, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return HasOne<BonusPayment, $this>
     */
    public function payment(): HasOne
    {
        return $this->hasOne(BonusPayment::class);
    }

    /**
     * @return HasMany<BonusCalculationInput, $this>
     */
    public function inputs(): HasMany
    {
        return $this->hasMany(BonusCalculationInput::class)->orderBy('id');
    }

    /**
     * Adjustments carried into this calculation.
     *
     * @return HasMany<BonusAdjustment, $this>
     */
    public function linkedAdjustments(): HasMany
    {
        return $this->hasMany(BonusAdjustment::class, 'linked_calculation_id')->orderBy('id');
    }
}
