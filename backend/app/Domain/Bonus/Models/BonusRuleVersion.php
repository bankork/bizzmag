<?php

namespace App\Domain\Bonus\Models;

use App\Domain\Bonus\Engine\RuleDefinition;
use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One version of a rule's definition (FR-BON-015, DR-009). Never changed:
 * editing a rule writes a new version, and calculations keep theirs.
 *
 * @property int $id
 * @property int $business_id
 * @property int $bonus_rule_id
 * @property int $version_no
 * @property array<string, mixed> $definition
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read BonusRule $rule
 * @property-read User $creator
 */
class BonusRuleVersion extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = ['business_id', 'bonus_rule_id', 'version_no', 'definition', 'created_by'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['definition' => 'array', 'version_no' => 'integer'];
    }

    /**
     * @return BelongsTo<BonusRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(BonusRule::class, 'bonus_rule_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function toDefinition(): RuleDefinition
    {
        return RuleDefinition::fromArray($this->definition);
    }
}
