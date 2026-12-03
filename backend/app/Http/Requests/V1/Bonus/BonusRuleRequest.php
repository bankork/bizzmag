<?php

namespace App\Http\Requests\V1\Bonus;

use App\Domain\Bonus\Engine\RuleDefinition;
use App\Domain\Identity\Models\Role;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/**
 * A bonus rule: a name and its definition (FR-BON-001 to 007). The
 * definition is checked by RuleDefinition, which names the field that is
 * wrong; the categories, people and roles it names must belong to this
 * salon. For "Try it" the name is not needed.
 */
class BonusRuleRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $ruleId = $this->route('rule');

        return [
            'name' => [$this->isPreview() ? 'nullable' : 'required', 'string', 'min:2', 'max:80',
                Rule::unique('bonus_rules', 'name')->where('business_id', app(CurrentBusiness::class)->require())->ignore(is_numeric($ruleId) ? (int) $ruleId : null)],
            'definition' => ['required', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.required' => 'Give the rule a name.', 'name.unique' => 'Another rule already has this name.'];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('definition')) {
                return;
            }

            try {
                $definition = RuleDefinition::fromArray((array) $this->input('definition'));
            } catch (InvalidArgumentException $error) {
                [$field, $message] = explode(': ', $error->getMessage(), 2) + [1 => ''];
                $validator->errors()->add("definition.{$field}", $message);

                return;
            }

            $businessId = app(CurrentBusiness::class)->require();
            $this->mustBelong($validator, 'definition.filters.category_ids', $definition->categoryIds,
                DB::table('catalogue_categories')->where('business_id', $businessId)->whereIn('id', $definition->categoryIds)->count(), 'service categories');
            $this->mustBelong($validator, 'definition.filters.employee_ids', $definition->employeeIds,
                DB::table('employee_profiles')->where('business_id', $businessId)->whereIn('id', $definition->employeeIds)->count(), 'staff');
            $this->mustBelong($validator, 'definition.filters.role_ids', $definition->roleIds,
                Role::query()->forBusiness($businessId)->whereIn('id', $definition->roleIds)->count(), 'roles');
        }];
    }

    public function name(): string
    {
        return trim((string) $this->validated('name'));
    }

    public function definition(): RuleDefinition
    {
        return RuleDefinition::fromArray((array) $this->validated('definition'));
    }

    private function isPreview(): bool
    {
        return $this->routeIs('api.v1.bonus-rules.preview');
    }

    /**
     * @param  list<int>  $ids
     */
    private function mustBelong(Validator $validator, string $field, array $ids, int $found, string $what): void
    {
        if ($found !== count($ids)) {
            $validator->errors()->add($field, "Choose {$what} from this salon.");
        }
    }
}
