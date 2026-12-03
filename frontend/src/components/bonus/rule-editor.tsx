"use client";

import { useState } from "react";
import { Plus, Trash2 } from "lucide-react";
import { describedBy, FormField } from "@/components/shared/form-field";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { useRoles } from "@/lib/api/admin";
import { bonusRequests, useBonusMutation } from "@/lib/api/bonuses";
import { useCategories } from "@/lib/api/catalogue";
import { ApiError } from "@/lib/api/errors";
import type { BonusBasis, BonusFormula, BonusResult, BonusRule, BonusRuleDefinition } from "@/lib/api/types";
import { useStaffDirectory } from "@/lib/api/visits";
import { BASIS_HELP, BASIS_LABELS, describeFormula, emptyDefinition } from "@/lib/bonus-rules";
import { formatBasisPoints, koboToNairaInput, parseNaira, parsePercent } from "@/lib/format";
import { formatKobo } from "@/lib/money";

type FormulaType = BonusFormula["type"];
type TierInput = { from: string; rate: string };

const FORMULAS: Record<FormulaType, { label: string; money: boolean; count: boolean }> = {
  percentage: { label: "A percentage", money: true, count: false },
  per_service: { label: "A fixed amount per service", money: false, count: true },
  threshold: { label: "A fixed amount once a target is reached", money: true, count: true },
  tiered: { label: "Tiers: a rate for each part", money: true, count: false },
};

/**
 * Create or edit a bonus rule (FR-BON-001 to 007). Saving an existing
 * rule makes a new version; bonuses already calculated keep theirs. "Try
 * it" asks the server what the rule pays for a sample figure.
 */
export function RuleEditor({ rule, onDone }: { rule?: BonusRule; onDone: () => void }) {
  const start = rule?.definition ?? emptyDefinition();
  const [name, setName] = useState(rule?.name ?? "");
  const [period, setPeriod] = useState(start.period);
  const [basis, setBasis] = useState<BonusBasis>(start.basis);
  const [type, setType] = useState<FormulaType>(start.formula.type);
  const [rate, setRate] = useState(start.formula.type === "percentage" ? trim(start.formula.rate_bp) : "5");
  const [amount, setAmount] = useState("amount_kobo" in start.formula ? koboToNairaInput(start.formula.amount_kobo) : "");
  const [threshold, setThreshold] = useState(start.formula.type === "threshold" ? (start.basis === "count" ? String(start.formula.threshold) : koboToNairaInput(start.formula.threshold)) : "");
  const [tiers, setTiers] = useState<TierInput[]>(
    start.formula.type === "tiered" ? start.formula.tiers.map((tier) => ({ from: koboToNairaInput(tier.from), rate: trim(tier.rate_bp) })) : [{ from: "0", rate: "0" }, { from: "300,000", rate: "3" }],
  );
  const [categories, setCategories] = useState<number[]>(start.filters.category_ids);
  const [roles, setRoles] = useState<number[]>(start.filters.role_ids);
  const [people, setPeople] = useState<number[]>(start.filters.employee_ids);
  const [minServices, setMinServices] = useState(start.minimums.service_count ? String(start.minimums.service_count) : "");
  const [minAllocated, setMinAllocated] = useState(start.minimums.allocated_kobo ? koboToNairaInput(start.minimums.allocated_kobo) : "");
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [failure, setFailure] = useState<string | null>(null);
  const [sample, setSample] = useState("");
  const [preview, setPreview] = useState<BonusResult | null>(null);
  const create = useBonusMutation(bonusRequests.createRule);
  const update = useBonusMutation(bonusRequests.updateRule);
  const money = basis !== "count";
  const formulas = (Object.keys(FORMULAS) as FormulaType[]).filter((key) => (money ? FORMULAS[key].money : FORMULAS[key].count));
  const id = rule ? `rule-${rule.id}` : "rule-new";

  function chooseBasis(next: BonusBasis) {
    setBasis(next);

    if (next === "count" && (type === "percentage" || type === "tiered")) {
      setType("per_service");
    }

    if (next !== "count" && type === "per_service") {
      setType("percentage");
    }

    setThreshold("");
  }

  /** The definition from the form, or the field errors that stop it. */
  function build(): BonusRuleDefinition | Record<string, string> {
    const problems: Record<string, string> = {};
    let formula: BonusFormula | null = null;

    if (type === "percentage") {
      const value = parsePercent(rate);
      formula = value && value > 0 ? { type, rate_bp: value } : null;
      problems.rate = formula ? "" : "Enter a percentage above 0 and up to 100.";
    } else if (type === "per_service") {
      const value = parseNaira(amount);
      formula = value && value > 0 ? { type, amount_kobo: value } : null;
      problems.amount = formula ? "" : "Enter an amount in naira.";
    } else if (type === "threshold") {
      const target = money ? parseNaira(threshold) : /^\d{1,5}$/.test(threshold.trim()) ? Number(threshold.trim()) : null;
      const value = parseNaira(amount);
      problems.threshold = target && target > 0 ? "" : money ? "Enter the target in naira." : "Enter the number of services.";
      problems.amount = value && value > 0 ? "" : "Enter an amount in naira.";
      formula = target && target > 0 && value && value > 0 ? { type, threshold: target, amount_kobo: value } : null;
    } else {
      const parsed = tiers.map((tier, index) => ({ from: index === 0 ? 0 : parseNaira(tier.from), rate_bp: parsePercent(tier.rate) }));
      const valid = parsed.every((tier, index) => tier.from !== null && tier.rate_bp !== null && (index === 0 || (tier.from ?? 0) > (parsed[index - 1].from ?? 0)));
      problems.tiers = valid ? "" : "Each tier needs a rate, and starts above the one before it.";
      formula = valid ? { type: "tiered", tiers: parsed.map((tier) => ({ from: tier.from ?? 0, rate_bp: tier.rate_bp ?? 0 })) } : null;
    }

    const services = minServices.trim() === "" ? null : /^\d{1,5}$/.test(minServices.trim()) && Number(minServices) > 0 ? Number(minServices) : -1;
    const allocated = minAllocated.trim() === "" ? null : parseNaira(minAllocated) ?? -1;
    problems.minServices = services === -1 ? "Enter a whole number of services, or leave it empty." : "";
    problems.minAllocated = allocated === -1 || allocated === 0 ? "Enter an amount in naira, or leave it empty." : "";

    const filled = Object.fromEntries(Object.entries(problems).filter(([, message]) => message !== ""));

    if (Object.keys(filled).length > 0 || formula === null) {
      return filled;
    }

    return {
      period,
      basis,
      formula,
      filters: { category_ids: categories, employee_ids: people, role_ids: roles },
      minimums: { service_count: services, allocated_kobo: allocated && allocated > 0 ? allocated : null },
    };
  }

  function definitionOrErrors(): BonusRuleDefinition | null {
    const result = build();

    if ("formula" in result) {
      setErrors({});

      return result as BonusRuleDefinition;
    }

    setErrors(result as Record<string, string>);

    return null;
  }

  async function tryIt() {
    setFailure(null);
    const definition = definitionOrErrors();
    const value = money ? parseNaira(sample) : /^\d{1,5}$/.test(sample.trim()) ? Number(sample.trim()) : null;

    if (!definition) {
      return;
    }

    if (value === null) {
      setErrors({ sample: money ? "Enter an amount in naira." : "Enter a number of services." });

      return;
    }

    try {
      setPreview(await bonusRequests.preview({ definition, sample: value }));
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  async function save() {
    setFailure(null);
    const definition = definitionOrErrors();

    if (name.trim().length < 2) {
      setErrors((current) => ({ ...current, name: "Give the rule a name." }));

      return;
    }

    if (!definition) {
      return;
    }

    try {
      if (rule) {
        await update.mutateAsync({ id: rule.id, name: name.trim(), definition });
      } else {
        await create.mutateAsync({ name: name.trim(), definition });
      }

      onDone();
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.fields).length > 0) {
        setErrors(Object.fromEntries(Object.entries(error.fields).map(([field, messages]) => [field.replace(/^definition\./, ""), messages[0]])));
      }

      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <form
      className="space-y-5 rounded-xl border bg-card p-4"
      aria-label={rule ? `Edit ${rule.name}` : "New bonus rule"}
      onSubmit={(event) => {
        event.preventDefault();
        void save();
      }}
    >
      <FormField id={`${id}-name`} label="Name" error={errors.name}>
        <Input id={`${id}-name`} value={name} onChange={(event) => setName(event.target.value)} maxLength={80} aria-describedby={describedBy(`${id}-name`, undefined, errors.name)} />
      </FormField>

      <div className="grid gap-4 sm:grid-cols-2">
        <FormField id={`${id}-period`} label="Period" hint={period === "weekly" ? "Monday to Sunday." : "The calendar month."}>
          <NativeSelect id={`${id}-period`} value={period} onChange={(event) => setPeriod(event.target.value as "weekly" | "monthly")} aria-describedby={`${id}-period-hint`}>
            <option value="monthly">Monthly</option>
            <option value="weekly">Weekly</option>
          </NativeSelect>
        </FormField>
        <FormField id={`${id}-basis`} label="Based on" hint={BASIS_HELP[basis]}>
          <NativeSelect id={`${id}-basis`} value={basis} onChange={(event) => chooseBasis(event.target.value as BonusBasis)} aria-describedby={`${id}-basis-hint`}>
            {(Object.keys(BASIS_LABELS) as BonusBasis[]).map((key) => (
              <option key={key} value={key}>
                {BASIS_LABELS[key][0].toUpperCase() + BASIS_LABELS[key].slice(1)}
              </option>
            ))}
          </NativeSelect>
        </FormField>
      </div>

      <fieldset className="space-y-3">
        <legend className="text-sm font-medium">How the bonus is worked out</legend>
        <NativeSelect id={`${id}-formula`} aria-label="Formula" value={type} onChange={(event) => setType(event.target.value as FormulaType)}>
          {formulas.map((key) => (
            <option key={key} value={key}>
              {FORMULAS[key].label}
            </option>
          ))}
        </NativeSelect>

        {type === "percentage" ? (
          <FormField id={`${id}-rate`} label="Percentage" error={errors.rate ?? errors["formula.rate_bp"]}>
            <Input id={`${id}-rate`} inputMode="decimal" value={rate} onChange={(event) => setRate(event.target.value)} className="w-32" />
          </FormField>
        ) : null}
        {type === "threshold" ? (
          <FormField id={`${id}-threshold`} label={money ? "Target (₦)" : "Target (services)"} error={errors.threshold ?? errors["formula.threshold"]}>
            <Input id={`${id}-threshold`} inputMode="decimal" value={threshold} onChange={(event) => setThreshold(event.target.value)} className="w-40" />
          </FormField>
        ) : null}
        {type === "per_service" || type === "threshold" ? (
          <FormField id={`${id}-amount`} label={type === "per_service" ? "Amount per service (₦)" : "Amount paid (₦)"} error={errors.amount ?? errors["formula.amount_kobo"]}>
            <Input id={`${id}-amount`} inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} className="w-40" />
          </FormField>
        ) : null}
        {type === "tiered" ? (
          <div className="space-y-2">
            {tiers.map((tier, index) => (
              <div key={index} className="flex flex-wrap items-end gap-2">
                <FormField id={`${id}-tier-${index}-from`} label={index === 0 ? "From ₦0" : `Tier ${index + 1} from (₦)`}>
                  <Input id={`${id}-tier-${index}-from`} inputMode="decimal" value={index === 0 ? "0" : tier.from} disabled={index === 0} className="w-36"
                    onChange={(event) => setTiers(tiers.map((other, at) => (at === index ? { ...other, from: event.target.value } : other)))} />
                </FormField>
                <FormField id={`${id}-tier-${index}-rate`} label="Rate (%)">
                  <Input id={`${id}-tier-${index}-rate`} inputMode="decimal" value={tier.rate} className="w-24"
                    onChange={(event) => setTiers(tiers.map((other, at) => (at === index ? { ...other, rate: event.target.value } : other)))} />
                </FormField>
                {index > 0 ? (
                  <Button type="button" variant="ghost" size="sm" aria-label={`Remove tier ${index + 1}`} onClick={() => setTiers(tiers.filter((_, at) => at !== index))}>
                    <Trash2 aria-hidden />
                  </Button>
                ) : null}
              </div>
            ))}
            {errors.tiers ? <p className="text-sm text-destructive">{errors.tiers}</p> : null}
            {tiers.length < 10 ? (
              <Button type="button" variant="outline" size="sm" onClick={() => setTiers([...tiers, { from: "", rate: "" }])}>
                <Plus aria-hidden />
                Add a tier
              </Button>
            ) : null}
          </div>
        ) : null}
      </fieldset>

      <Filters id={id} categories={categories} setCategories={setCategories} roles={roles} setRoles={setRoles} people={people} setPeople={setPeople} errors={errors} />

      <fieldset className="grid gap-4 sm:grid-cols-2">
        <legend className="mb-2 text-sm font-medium">Minimums (optional, all must be met)</legend>
        <FormField id={`${id}-min-services`} label="At least this many services" error={errors.minServices}>
          <Input id={`${id}-min-services`} inputMode="numeric" value={minServices} onChange={(event) => setMinServices(event.target.value)} className="w-32" />
        </FormField>
        <FormField id={`${id}-min-allocated`} label="At least this much allocated (₦)" error={errors.minAllocated}>
          <Input id={`${id}-min-allocated`} inputMode="decimal" value={minAllocated} onChange={(event) => setMinAllocated(event.target.value)} className="w-40" />
        </FormField>
      </fieldset>

      <div className="space-y-2 rounded-lg border border-dashed p-3">
        <p className="text-sm font-medium">Try it</p>
        <div className="flex flex-wrap items-end gap-2">
          <FormField id={`${id}-sample`} label={money ? "If someone has (₦)" : "If someone does (services)"} error={errors.sample}>
            <Input id={`${id}-sample`} inputMode="decimal" value={sample} onChange={(event) => setSample(event.target.value)} className="w-40" />
          </FormField>
          <Button type="button" variant="outline" onClick={tryIt}>
            Show the bonus
          </Button>
        </div>
        {preview ? (
          <p className="text-sm" data-testid="rule-preview">
            The rule pays <strong>{formatKobo(preview.formula_kobo)}</strong>
            {preview.steps.length > 1 ? ` (${preview.steps.map((step) => `${formatBasisPoints(step.rate_bp)} of ${formatKobo(step.on)}`).join(" + ")})` : ""}.
          </p>
        ) : null}
      </div>

      {failure ? <Alert variant="destructive">{failure}</Alert> : null}
      <div className="flex flex-wrap gap-2">
        <Button type="submit" disabled={create.isPending || update.isPending}>
          {rule ? "Save as a new version" : "Create rule"}
        </Button>
        <Button type="button" variant="outline" onClick={onDone}>
          Cancel
        </Button>
      </div>
      {rule?.definition ? <p className="text-xs text-muted-foreground">Now: {describeFormula(rule.definition)}. Bonuses already calculated keep the version they used.</p> : null}
    </form>
  );
}

type FiltersProps = {
  id: string;
  categories: number[];
  setCategories: (ids: number[]) => void;
  roles: number[];
  setRoles: (ids: number[]) => void;
  people: number[];
  setPeople: (ids: number[]) => void;
  errors: Record<string, string>;
};

function Filters({ id, categories, setCategories, roles, setRoles, people, setPeople, errors }: FiltersProps) {
  const allCategories = useCategories();
  const allRoles = useRoles();
  const staff = useStaffDirectory();
  const toggle = (list: number[], value: number, set: (ids: number[]) => void) => set(list.includes(value) ? list.filter((item) => item !== value) : [...list, value]);

  return (
    <fieldset className="space-y-3">
      <legend className="text-sm font-medium">Who and what counts</legend>
      <p className="text-xs text-muted-foreground">Leave a group empty to count everything in it.</p>
      <div className="grid gap-4 md:grid-cols-3">
        <CheckList
          title="Service categories"
          name={`${id}-categories`}
          options={(allCategories.data ?? []).filter((category) => category.type === "service").map((category) => ({ id: category.id, label: category.name }))}
          selected={categories}
          onToggle={(value) => toggle(categories, value, setCategories)}
          error={errors["filters.category_ids"]}
        />
        <CheckList
          title="Roles"
          name={`${id}-roles`}
          options={(allRoles.data ?? []).map((role) => ({ id: role.id, label: role.name }))}
          selected={roles}
          onToggle={(value) => toggle(roles, value, setRoles)}
          error={errors["filters.role_ids"]}
        />
        <CheckList
          title="People"
          name={`${id}-people`}
          options={(staff.data ?? []).map((member) => ({ id: member.id, label: member.name }))}
          selected={people}
          onToggle={(value) => toggle(people, value, setPeople)}
          error={errors["filters.employee_ids"]}
        />
      </div>
    </fieldset>
  );
}

function CheckList({ title, name, options, selected, onToggle, error }: { title: string; name: string; options: { id: number; label: string }[]; selected: number[]; onToggle: (id: number) => void; error?: string }) {
  return (
    <div className="space-y-1" role="group" aria-labelledby={`${name}-title`}>
      <p id={`${name}-title`} className="text-sm">
        {title} <span className="text-xs text-muted-foreground">({selected.length === 0 ? "all" : `${selected.length} chosen`})</span>
      </p>
      <div className="max-h-40 space-y-1 overflow-y-auto rounded-md border p-2">
        {options.map((option) => (
          <label key={option.id} className="flex items-center gap-2 text-sm">
            <input type="checkbox" className="size-4" checked={selected.includes(option.id)} onChange={() => onToggle(option.id)} />
            {option.label}
          </label>
        ))}
        {options.length === 0 ? <p className="text-xs text-muted-foreground">None</p> : null}
      </div>
      {error ? <p className="text-sm text-destructive">{error}</p> : null}
    </div>
  );
}

function trim(basisPoints: number): string {
  return formatBasisPoints(basisPoints).replace(/%$/, "");
}
