<?php

namespace App\Domain\Bonus\Models;

use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One calculation of a rule for a finished period (FR-BON-019): who ran
 * it, its lines, and the people who did not qualify, with the reason. A
 * later run of the same period replaces it (FR-BON-018).
 *
 * @property int $id
 * @property int $business_id
 * @property int $bonus_rule_id
 * @property int $bonus_rule_version_id
 * @property string $period_start
 * @property string $period_end
 * @property list<array<string, mixed>> $not_qualified
 * @property int $calculated_by
 * @property Carbon $calculated_at
 * @property ?Carbon $replaced_at
 * @property-read BonusRule $rule
 * @property-read BonusRuleVersion $version
 * @property-read User $calculator
 * @property-read Collection<int, BonusCalculation> $calculations
 */
class BonusRun extends Model
{
    use BelongsToBusiness;

    public $timestamps = false;

    protected $fillable = ['business_id', 'bonus_rule_id', 'bonus_rule_version_id', 'period_start', 'period_end', 'not_qualified', 'calculated_by', 'calculated_at', 'replaced_at'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'string',
            'period_end' => 'string',
            'not_qualified' => 'array',
            'calculated_at' => 'datetime',
            'replaced_at' => 'datetime',
        ];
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
     * @return BelongsTo<User, $this>
     */
    public function calculator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by');
    }

    /**
     * @return HasMany<BonusCalculation, $this>
     */
    public function calculations(): HasMany
    {
        return $this->hasMany(BonusCalculation::class)->orderBy('id');
    }
}
