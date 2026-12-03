"use client";

import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import type { BonusAdjustment, BonusLine, BonusStatus } from "@/lib/api/types";
import { BASIS_LABELS, describeFormula, formatBasisValue } from "@/lib/bonus-rules";
import { formatBasisPoints, formatBusinessDay } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { cn } from "cn";

export const BONUS_STATUS: Record<BonusStatus, { label: string; variant: "muted" | "warning" | "success" | "secondary" }> = {
  calculated: { label: "Waiting for approval", variant: "warning" },
  approved: { label: "Approved, not paid", variant: "secondary" },
  paid: { label: "Paid", variant: "success" },
  voided: { label: "Voided", variant: "muted" },
};

export function BonusStatusBadge({ status }: { status: BonusStatus }) {
  return <Badge variant={BONUS_STATUS[status].variant}>{BONUS_STATUS[status].label}</Badge>;
}

/** A signed amount: "+₦100.00" or "-₦100.00". */
export function SignedAmount({ kobo }: { kobo: number }) {
  return <span className={cn("tabular-nums", kobo < 0 ? "text-destructive" : "")}>{`${kobo > 0 ? "+" : ""}${formatKobo(kobo)}`}</span>;
}

/** One bonus in a sentence or two: period, rule, how it was reached and the payout. */
export function BonusLineSummary({ line, own = false }: { line: BonusLine; own?: boolean }) {
  const closedWithoutPayout = line.status === "paid" && line.payment === null;

  return (
    <div className="space-y-1 rounded-lg border p-3 text-sm" data-testid="bonus-line">
      <p className="flex flex-wrap items-center justify-between gap-2">
        <span className="font-medium">
          {line.period.label}, {line.rule.name}
        </span>
        <BonusStatusBadge status={line.status} />
      </p>
      <p className="text-muted-foreground">
        {line.basis ? `${formatBasisValue(line.basis, line.basis_value)} ${line.basis === "count" ? "" : BASIS_LABELS[line.basis]}`.trim() : null}
        {line.definition ? `. ${describeFormula(line.definition)}` : null}
      </p>
      <p className="flex flex-wrap gap-x-4 gap-y-1">
        <span>Bonus {formatKobo(line.formula_kobo)}</span>
        {line.adjustments_kobo !== 0 ? (
          <span>
            Adjustments <SignedAmount kobo={line.adjustments_kobo} />
          </span>
        ) : null}
        <span className="font-semibold">Payable {formatKobo(line.payable_kobo)}</span>
      </p>
      {line.carry_forward_kobo < 0 ? (
        <p className="text-amber-800 dark:text-amber-300">{formatKobo(-line.carry_forward_kobo)} is taken off {own ? "your" : "their"} next bonus.</p>
      ) : null}
      {line.payment ? (
        <p className="text-emerald-800 dark:text-emerald-300">
          Paid {formatBusinessDay(line.payment.paid_on)} by {line.payment.method_label.toLowerCase()}
          {line.payment.reference ? `, ${line.payment.reference}` : ""}
        </p>
      ) : null}
      {closedWithoutPayout ? <p className="text-muted-foreground">Closed with nothing to pay.</p> : null}
      {line.adjustments && line.adjustments.length > 0 ? <AdjustmentList adjustments={line.adjustments} /> : null}
    </div>
  );
}

export function AdjustmentList({ adjustments }: { adjustments: BonusAdjustment[] }) {
  return (
    <ul className="space-y-1 text-xs text-muted-foreground" aria-label="Adjustments">
      {adjustments.map((adjustment) => (
        <li key={adjustment.id}>
          <SignedAmount kobo={adjustment.amount_kobo} /> from {adjustment.origin_period.label}: {adjustment.reason}
        </li>
      ))}
    </ul>
  );
}

/** How the formula amount was reached, one step per tier or calculation. */
export function FormulaSteps({ line }: { line: BonusLine }) {
  const steps = line.breakdown?.steps ?? [];
  const basis = line.basis;

  if (!line.breakdown) {
    return null;
  }

  if (line.breakdown.unmet_minimums.length > 0) {
    return <p className="text-sm">A minimum was not met, so the rule pays nothing this period.</p>;
  }

  return (
    <ul className="space-y-0.5 text-sm" aria-label="How it was worked out">
      {steps.map((step, index) => (
        <li key={index} className="tabular-nums">
          {"services" in step
            ? `${step.services} × ${formatKobo(step.each_kobo)} = ${formatKobo(step.amount_kobo)}`
            : "threshold" in step
              ? `${formatBasisValue(basis, step.basis)} against ${formatBasisValue(basis, step.threshold)} needed: ${formatKobo(step.amount_kobo)}`
              : `${formatBasisPoints(step.rate_bp)} of ${formatKobo(step.on)} = ${formatKobo(step.amount_kobo)}`}
        </li>
      ))}
    </ul>
  );
}

/** The bills a bonus used, with the share of each that was paid when it was calculated (FR-BON-021). */
export function BonusInputsTable({ line }: { line: BonusLine }) {
  const inputs = line.inputs ?? [];

  if (inputs.length === 0) {
    return <p className="text-sm text-muted-foreground">No billed services in this period.</p>;
  }

  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[34rem] text-sm">
        <caption className="pb-2 text-left font-medium">Bills used ({inputs.length})</caption>
        <thead>
          <tr className="border-b text-left text-xs text-muted-foreground">
            <th scope="col" className="py-1.5 font-medium">
              Bill
            </th>
            <th scope="col" className="py-1.5 font-medium">
              Service
            </th>
            <th scope="col" className="py-1.5 text-right font-medium">
              Share
            </th>
            <th scope="col" className="py-1.5 text-right font-medium">
              Allocated
            </th>
            <th scope="col" className="py-1.5 text-right font-medium">
              Paid when calculated
            </th>
          </tr>
        </thead>
        <tbody>
          {inputs.map((input, index) => (
            <tr key={index} className="border-b last:border-0">
              <td className="py-1.5">
                <Link href={`/desk/visit/?id=${input.order_id}`} className="underline underline-offset-2">
                  {input.invoice_number}
                </Link>
              </td>
              <td className="py-1.5">{input.service}</td>
              <td className="py-1.5 text-right tabular-nums">{formatBasisPoints(input.share_bp)}</td>
              <td className="py-1.5 text-right tabular-nums">{formatKobo(input.allocated_kobo)}</td>
              <td className="py-1.5 text-right tabular-nums">
                {formatKobo(input.paid_kobo)} of {formatKobo(input.total_kobo)}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
