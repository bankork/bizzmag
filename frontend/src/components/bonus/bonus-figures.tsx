"use client";

import Link from "next/link";
import { useState } from "react";
import { Pager } from "@/components/shared/data-table";
import { Skeleton } from "@/components/ui/skeleton";
import { useBonusInputs } from "@/lib/api/bonuses";
import { Badge } from "@/components/ui/badge";
import type { BonusAdjustment, BonusLine, BonusStatus } from "@/lib/api/types";
import {
  BASIS_LABELS,
  describeFormula,
  formatBasisValue,
} from "@/lib/bonus-rules";
import { formatBasisPoints, formatBusinessDay } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { cn } from "cn";

export const BONUS_STATUS: Record<
  BonusStatus,
  { label: string; variant: "muted" | "warning" | "success" | "secondary" }
> = {
  calculated: { label: "Waiting for approval", variant: "warning" },
  approved: { label: "Approved, not paid", variant: "secondary" },
  paid: { label: "Paid", variant: "success" },
  voided: { label: "Voided", variant: "muted" },
};

export function BonusStatusBadge({ status }: { status: BonusStatus }) {
  return (
    <Badge variant={BONUS_STATUS[status].variant}>
      {BONUS_STATUS[status].label}
    </Badge>
  );
}

/** A signed amount: "+₦100.00" or "-₦100.00". */
export function SignedAmount({ kobo }: { kobo: number }) {
  return (
    <span
      className={cn("tabular-nums", kobo < 0 ? "text-destructive" : "")}
    >{`${kobo > 0 ? "+" : ""}${formatKobo(kobo)}`}</span>
  );
}

/** One bonus in a sentence or two: period, rule, how it was reached and the payout. */
export function BonusLineSummary({
  line,
  own = false,
}: {
  line: BonusLine;
  own?: boolean;
}) {
  const closedWithoutPayout = line.status === "paid" && line.payment === null;

  return (
    <div
      className="space-y-1 rounded-lg border p-3 text-sm"
      data-testid="bonus-line"
    >
      <p className="flex flex-wrap items-center justify-between gap-2">
        <span className="font-medium">
          {line.period.label}, {line.rule.name}
        </span>
        <BonusStatusBadge status={line.status} />
      </p>
      <p className="text-muted-foreground">
        {line.basis
          ? `${formatBasisValue(line.basis, line.basis_value)} ${line.basis === "count" ? "" : BASIS_LABELS[line.basis]}`.trim()
          : null}
        {line.definition ? `. ${describeFormula(line.definition)}` : null}
      </p>
      <p className="flex flex-wrap gap-x-4 gap-y-1">
        <span>Bonus {formatKobo(line.formula_kobo)}</span>
        {line.adjustments_kobo !== 0 ? (
          <span>
            Adjustments <SignedAmount kobo={line.adjustments_kobo} />
          </span>
        ) : null}
        <span className="font-semibold">
          Payable {formatKobo(line.payable_kobo)}
        </span>
      </p>
      {line.carry_forward_kobo < 0 ? (
        <p className="text-amber-800 dark:text-amber-300">
          {formatKobo(-line.carry_forward_kobo)} is taken off{" "}
          {own ? "your" : "their"} next bonus.
        </p>
      ) : null}
      {line.payment ? (
        <p className="text-emerald-800 dark:text-emerald-300">
          Paid {formatBusinessDay(line.payment.paid_on)} by{" "}
          {line.payment.method_label.toLowerCase()}
          {line.payment.reference ? `, ${line.payment.reference}` : ""}
        </p>
      ) : null}
      {closedWithoutPayout ? (
        <p className="text-muted-foreground">Closed with nothing to pay.</p>
      ) : null}
      {line.adjustments && line.adjustments.length > 0 ? (
        <AdjustmentList adjustments={line.adjustments} />
      ) : null}
    </div>
  );
}

export function AdjustmentList({
  adjustments,
}: {
  adjustments: BonusAdjustment[];
}) {
  return (
    <ul
      className="space-y-1 text-xs text-muted-foreground"
      aria-label="Adjustments"
    >
      {adjustments.map((adjustment) => (
        <li key={adjustment.id}>
          <SignedAmount kobo={adjustment.amount_kobo} /> from{" "}
          {adjustment.origin_period.label}: {adjustment.reason}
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
    return (
      <p className="text-sm">
        A minimum was not met, so the rule pays nothing this period.
      </p>
    );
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

/**
 * The bills a bonus used, with the share of each that was paid when it was
 * calculated (FR-BON-021). Fetched and shown a page at a time, so a busy
 * month stays quick to open.
 */
export function BonusInputsTable({ line }: { line: BonusLine }) {
  const [paging, setPaging] = useState({ page: 1, perPage: 10 });
  const inputs = useBonusInputs(line.id, paging);
  const summary = line.inputs_summary;

  if (summary && summary.count === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        No billed services in this period.
      </p>
    );
  }

  const services = summary?.by_service ?? [];
  const biggest = Math.max(
    1,
    ...services.map((service) => service.allocated_kobo),
  );

  return (
    <div className="flex flex-col gap-3">
      {services.length > 0 ? (
        <section
          aria-label="Services counted"
          className="rounded-[14px] border bg-card p-4"
        >
          <p className="font-semibold">Services counted</p>
          <p className="mb-3 text-xs text-muted-foreground">
            What this bonus rests on, biggest first. The bills behind each are
            listed below.
          </p>
          <ul className="grid gap-x-6 gap-y-2.5 md:grid-cols-2">
            {services.map((service) => (
              <li key={service.service} className="flex flex-col gap-1">
                <div className="flex items-baseline justify-between gap-2 text-[13px]">
                  <span className="min-w-0 truncate font-semibold">
                    {service.service}
                  </span>
                  <span className="shrink-0 text-muted-foreground tabular-nums">
                    {service.bills} {service.bills === 1 ? "bill" : "bills"} ·{" "}
                    <span className="font-semibold text-foreground">
                      {formatKobo(service.allocated_kobo)}
                    </span>
                  </span>
                </div>
                <span className="h-1.5 overflow-hidden rounded-full bg-[#f1ecf4]">
                  <span
                    className="block h-full rounded-full bg-primary"
                    style={{
                      width: `${(service.allocated_kobo / biggest) * 100}%`,
                    }}
                  />
                </span>
              </li>
            ))}
          </ul>
        </section>
      ) : null}
      <div className="rounded-[14px] border bg-card">
        <div className="flex flex-wrap items-baseline justify-between gap-2 px-4 pt-3.5 pb-2">
          <p className="font-semibold">
            Bills used
            {summary ? ` (${summary.count.toLocaleString("en-NG")})` : ""}
          </p>
          {summary ? (
            <p className="text-xs text-muted-foreground">
              Allocated in total:{" "}
              <span className="font-semibold text-foreground tabular-nums">
                {formatKobo(summary.allocated_kobo)}
              </span>
            </p>
          ) : null}
        </div>
        <div className="overflow-x-auto">
          <table
            className="w-full min-w-[34rem] text-sm"
            aria-label="Bills used"
            aria-busy={inputs.isPending || inputs.isPlaceholderData}
          >
            <thead>
              <tr className="border-y bg-[#faf8fc] text-left text-xs text-muted-foreground">
                <th scope="col" className="px-4 py-2 font-semibold">
                  Bill
                </th>
                <th scope="col" className="px-2 py-2 font-semibold">
                  Service
                </th>
                <th scope="col" className="px-2 py-2 text-right font-semibold">
                  Share
                </th>
                <th scope="col" className="px-2 py-2 text-right font-semibold">
                  Allocated
                </th>
                <th scope="col" className="px-4 py-2 text-right font-semibold">
                  Paid when calculated
                </th>
              </tr>
            </thead>
            <tbody>
              {!inputs.data
                ? Array.from({ length: 3 }, (_, index) => (
                    <tr key={index}>
                      <td colSpan={5} className="px-4 py-2">
                        <Skeleton className="h-6" />
                      </td>
                    </tr>
                  ))
                : inputs.data.items.map((input, index) => (
                    <tr
                      key={`${input.invoice_number}-${index}`}
                      className={cn(
                        "border-b border-[#f3eff6] last:border-0",
                        inputs.isPlaceholderData && "opacity-60",
                      )}
                    >
                      <td className="px-4 py-2">
                        <Link
                          href={`/desk/visit/?id=${input.order_id}`}
                          className="font-semibold text-primary tabular-nums hover:underline"
                        >
                          {input.invoice_number}
                        </Link>
                      </td>
                      <td className="px-2 py-2">{input.service}</td>
                      <td className="px-2 py-2 text-right tabular-nums">
                        {formatBasisPoints(input.share_bp)}
                      </td>
                      <td className="px-2 py-2 text-right tabular-nums">
                        {formatKobo(input.allocated_kobo)}
                      </td>
                      <td className="px-4 py-2 text-right tabular-nums">
                        {formatKobo(input.paid_kobo)} of{" "}
                        {formatKobo(input.total_kobo)}
                      </td>
                    </tr>
                  ))}
            </tbody>
          </table>
        </div>
        <div className="border-t px-4 py-2.5">
          <Pager
            pagination={inputs.data?.pagination}
            onPage={(page) => setPaging((current) => ({ ...current, page }))}
            onPageSize={(perPage) => setPaging({ page: 1, perPage })}
            noun="bill"
          />
        </div>
      </div>
    </div>
  );
}
