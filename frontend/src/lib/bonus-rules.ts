import { formatBasisPoints } from "@/lib/format";
import { formatKoboCompact } from "@/lib/money";
import type { BonusBasis, BonusResult, BonusRuleDefinition } from "@/lib/api/types";

/**
 * Bonus rules in plain words (PRD-7.14-1). Amounts stay kobo and rates
 * basis points; these helpers only describe what the server calculates.
 */

export const BASIS_LABELS: Record<BonusBasis, string> = {
  allocated: "allocated contribution",
  collected: "collected contribution",
  count: "number of services",
};

export const BASIS_HELP: Record<BonusBasis, string> = {
  allocated: "Each person's share of what was billed for the services they did, after discounts and before tax.",
  collected: "Allocated contribution, counted only for the part of each bill that had been paid when the bonus was calculated.",
  count: "Each service a person worked on counts 1, also when colleagues worked on it with them.",
};

/** "₦20,000" for money, "60 services" for a count. */
export function formatBasisValue(basis: BonusBasis | null | undefined, value: number): string {
  return basis === "count" ? `${value} ${value === 1 ? "service" : "services"}` : formatKoboCompact(value);
}

/** The formula as one sentence, for example "5% of monthly allocated contribution". */
export function describeFormula(definition: BonusRuleDefinition): string {
  const period = definition.period === "weekly" ? "weekly" : "monthly";
  const per = definition.period === "weekly" ? "a week" : "a month";
  const basis = BASIS_LABELS[definition.basis];
  const formula = definition.formula;

  switch (formula.type) {
    case "percentage":
      return `${formatBasisPoints(formula.rate_bp)} of ${period} ${basis}`;
    case "per_service":
      return `${formatKoboCompact(formula.amount_kobo)} for each service ${per}`;
    case "threshold":
      return `${formatKoboCompact(formula.amount_kobo)} ${per} once ${period} ${basis} reaches ${formatBasisValue(definition.basis, formula.threshold)}`;
    case "tiered":
      return `Tiers on ${period} ${basis}: ${describeTiers(formula.tiers)}`;
  }
}

/** "0% up to ₦300,000, 3% from ₦300,000 to ₦500,000, 5% above ₦500,000". */
export function describeTiers(tiers: { from: number; rate_bp: number }[]): string {
  return tiers
    .map((tier, index) => {
      const next = tiers[index + 1];
      const rate = formatBasisPoints(tier.rate_bp);

      if (!next) {
        return index === 0 ? `${rate} of all of it` : `${rate} above ${formatKoboCompact(tier.from)}`;
      }

      return index === 0 ? `${rate} up to ${formatKoboCompact(next.from)}` : `${rate} from ${formatKoboCompact(tier.from)} to ${formatKoboCompact(next.from)}`;
    })
    .join(", ");
}

/** The minimums as one sentence, or null when there are none. */
export function describeMinimums(definition: BonusRuleDefinition): string | null {
  const parts: string[] = [];

  if (definition.minimums.service_count) {
    parts.push(`at least ${definition.minimums.service_count} services`);
  }

  if (definition.minimums.allocated_kobo) {
    parts.push(`at least ${formatKoboCompact(definition.minimums.allocated_kobo)} allocated`);
  }

  return parts.length === 0 ? null : `Only with ${parts.join(" and ")}.`;
}

/** Why someone did not qualify, for example "38 services, the minimum is 40". */
export function describeUnmet(unmet: BonusResult["unmet_minimums"]): string {
  if (unmet.length === 0) {
    return "Nothing earned under this rule";
  }

  return unmet
    .map((item) =>
      item.measure === "service_count"
        ? `${item.actual} services, the minimum is ${item.required}`
        : `${formatKoboCompact(item.actual)} allocated, the minimum is ${formatKoboCompact(item.required)}`,
    )
    .join("; ");
}

/** A rule with nothing filled in yet, for the editor. */
export function emptyDefinition(): BonusRuleDefinition {
  return {
    period: "monthly",
    basis: "allocated",
    formula: { type: "percentage", rate_bp: 500 },
    filters: { category_ids: [], employee_ids: [], role_ids: [] },
    minimums: { service_count: null, allocated_kobo: null },
  };
}

/** The first day of the latest finished week (Monday) or month, from a business day. */
export function lastFinishedPeriodStart(kind: "weekly" | "monthly", today: string): string {
  const [year, month, day] = today.split("-").map(Number);
  const date = new Date(Date.UTC(year, month - 1, day));

  if (kind === "monthly") {
    return new Date(Date.UTC(year, month - 2, 1)).toISOString().slice(0, 10);
  }

  const monday = new Date(date);
  monday.setUTCDate(date.getUTCDate() - ((date.getUTCDay() + 6) % 7) - 7);

  return monday.toISOString().slice(0, 10);
}
