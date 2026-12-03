<?php

namespace App\Domain\Bonus\Support;

use App\Domain\Bonus\Engine\RuleDefinition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Applies a rule's people filters (FR-BON-005): named people, roles, or
 * both (both must match). Roles are the person's roles now.
 */
final class EligiblePeople
{
    /**
     * @param  list<int>  $employeeIds
     * @return list<int>
     */
    public function filter(int $businessId, RuleDefinition $rule, array $employeeIds): array
    {
        if ($rule->employeeIds !== []) {
            $employeeIds = array_values(array_intersect($employeeIds, $rule->employeeIds));
        }

        if ($rule->roleIds === [] || $employeeIds === []) {
            return $employeeIds;
        }

        return DB::table('employee_profiles')
            ->join('model_has_roles', function ($join): void {
                $join->on('model_has_roles.model_id', '=', 'employee_profiles.user_id')->where('model_has_roles.model_type', (new User)->getMorphClass());
            })
            ->where('employee_profiles.business_id', $businessId)
            ->whereIn('employee_profiles.id', $employeeIds)
            ->whereIn('model_has_roles.role_id', $rule->roleIds)
            ->distinct()->orderBy('employee_profiles.id')->pluck('employee_profiles.id')
            ->map(fn ($id) => (int) $id)->values()->all();
    }
}
