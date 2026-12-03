<?php

namespace App\Domain\Bonus\Actions;

use App\Domain\Bonus\Engine\RuleDefinition;
use App\Domain\Bonus\Models\BonusRule;
use App\Domain\Bonus\Models\BonusRuleVersion;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates a bonus rule, edits it (a new version: FR-BON-015), and switches
 * it off or on. Calculations keep the version they used, so an edit never
 * changes an existing bonus (BR-024).
 */
final class SaveBonusRule
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function create(User $actor, string $name, RuleDefinition $definition): BonusRule
    {
        return DB::transaction(function () use ($actor, $name, $definition): BonusRule {
            $rule = BonusRule::query()->create(['name' => $name, 'is_active' => true, 'created_by' => $actor->id]);
            $version = $this->version($rule, 1, $definition, $actor);
            $rule->forceFill(['current_version_id' => $version->id])->save();

            $this->audit->record(new AuditEntry('bonus_rule.created', 'bonus_rule', $rule->id,
                after: ['name' => $name, 'version_no' => 1, 'definition' => $definition->toArray()], actorId: $actor->id, businessId: $rule->business_id));

            return $rule;
        }, 3);
    }

    public function update(User $actor, int $ruleId, string $name, RuleDefinition $definition): BonusRule
    {
        return DB::transaction(function () use ($actor, $ruleId, $name, $definition): BonusRule {
            $rule = BonusRule::query()->with('currentVersion')->lockForUpdate()->findOrFail($ruleId);
            $before = ['name' => $rule->name, 'version_no' => $rule->currentVersion?->version_no, 'definition' => $rule->currentVersion?->definition];
            $changed = $rule->currentVersion === null || $rule->currentVersion->toDefinition()->toArray() !== $definition->toArray();

            if ($changed) {
                $next = (int) BonusRuleVersion::query()->where('bonus_rule_id', $rule->id)->max('version_no') + 1;
                $rule->current_version_id = $this->version($rule, $next, $definition, $actor)->id;
            }

            $rule->name = $name;

            if (! $rule->isDirty()) {
                return $rule;
            }

            $rule->save();
            $rule->load('currentVersion');

            $this->audit->record(new AuditEntry('bonus_rule.updated', 'bonus_rule', $rule->id,
                before: $before, after: ['name' => $name, 'version_no' => $rule->currentVersion?->version_no, 'definition' => $definition->toArray()],
                actorId: $actor->id, businessId: $rule->business_id));

            return $rule;
        }, 3);
    }

    public function setActive(User $actor, int $ruleId, bool $active): BonusRule
    {
        return DB::transaction(function () use ($actor, $ruleId, $active): BonusRule {
            $rule = BonusRule::query()->lockForUpdate()->findOrFail($ruleId);

            if ($rule->is_active === $active) {
                return $rule;
            }

            $rule->forceFill(['is_active' => $active])->save();
            $this->audit->record(new AuditEntry($active ? 'bonus_rule.activated' : 'bonus_rule.deactivated', 'bonus_rule', $rule->id,
                before: ['is_active' => ! $active], after: ['is_active' => $active, 'name' => $rule->name], actorId: $actor->id, businessId: $rule->business_id));

            return $rule;
        }, 3);
    }

    private function version(BonusRule $rule, int $number, RuleDefinition $definition, User $actor): BonusRuleVersion
    {
        return BonusRuleVersion::query()->create([
            'business_id' => $rule->business_id,
            'bonus_rule_id' => $rule->id,
            'version_no' => $number,
            'definition' => $definition->toArray(),
            'created_by' => $actor->id,
        ]);
    }
}
