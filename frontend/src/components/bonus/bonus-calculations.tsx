"use client";

import { useState } from "react";
import { Gift } from "lucide-react";
import { cn } from "cn";
import { Pager, usePaging } from "@/components/shared/data-table";
import { EmptyState } from "@/components/shared/kit";
import { AdjustmentList, BonusInputsTable, BonusStatusBadge, FormulaSteps, SignedAmount } from "@/components/bonus/bonus-figures";
import { BonusTabs } from "@/components/bonus/bonus-tabs";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { FormField } from "@/components/shared/form-field";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Skeleton } from "@/components/ui/skeleton";
import { bonusRequests, useBonusLine, useBonusMutation, useBonusRules, useBonusRun, useBonusRuns } from "@/lib/api/bonuses";
import { ApiError } from "@/lib/api/errors";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import type { BonusLine, BonusRule, BonusRun, BonusRunBrief } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { describeFormula, describeUnmet, formatBasisValue, lastFinishedPeriodStart } from "@/lib/bonus-rules";
import { formatBusinessDay, formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";

/** Today as a business day in Lagos. */
function lagosToday(): string {
  return new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lagos", year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date());
}

/** The last few finished periods of a rule, newest first. */
export function finishedPeriods(kind: "weekly" | "monthly", today: string, count = 6): { start: string; label: string }[] {
  const periods: { start: string; label: string }[] = [];
  let start = lastFinishedPeriodStart(kind, today);

  for (let index = 0; index < count; index++) {
    const [year, month, day] = start.split("-").map(Number);
    const date = new Date(Date.UTC(year, month - 1, day));
    const label =
      kind === "monthly"
        ? new Intl.DateTimeFormat("en-GB", { month: "long", year: "numeric", timeZone: "UTC" }).format(date)
        : `Week of ${new Intl.DateTimeFormat("en-GB", { day: "numeric", month: "short", year: "numeric", timeZone: "UTC" }).format(date)}`;
    periods.push({ start, label });
    start = kind === "monthly" ? new Date(Date.UTC(year, month - 2, 1)).toISOString().slice(0, 10) : new Date(Date.UTC(year, month - 1, day - 7)).toISOString().slice(0, 10);
  }

  return periods;
}

/**
 * Admin › Bonuses (SRS §6.9): calculate a rule for a finished period, then
 * review each person's bonus with the bills it used, approve (one or the
 * whole period), void with a reason, and record the single payout.
 */
export function BonusCalculations() {
  const auth = useAuth();
  const paging = usePaging();
  const runs = useBonusRuns(undefined, paging.query);
  const [open, setOpen] = useState<number | null>(null);
  const rows = runs.data?.items;

  return (
    <div>
      <BonusTabs />
      <div className="flex flex-col gap-5">
        {auth.can("bonus.calculate") ? <CalculateForm onCalculated={(run) => setOpen(run.id)} /> : null}
        {runs.isPending ? <Skeleton className="h-40 w-full rounded-[18px]" /> : null}
        {runs.isError ? <Alert variant="destructive">{runs.error.message}</Alert> : null}
        {rows?.length === 0 ? <EmptyState icon={Gift} title="No bonuses calculated yet">Choose a rule and a finished period above.</EmptyState> : null}
        {rows && rows.length > 0 ? (
          <div className="overflow-hidden rounded-[18px] border bg-card">
            <ul className={cn("divide-y divide-[#f5f1f7]", runs.isPlaceholderData && "opacity-60")} aria-label="Calculated periods">
              {rows.map((run) => (
                <li key={run.id}>
                  <RunRow run={run} open={open === run.id} onOpen={() => setOpen(open === run.id ? null : run.id)} />
                  {open === run.id ? <RunDetail id={run.id} /> : null}
                </li>
              ))}
            </ul>
            <div className="border-t px-5 py-3">
              <Pager pagination={runs.data?.pagination} onPage={paging.onPage} onPageSize={paging.onPageSize} noun="period" />
            </div>
          </div>
        ) : null}
      </div>
    </div>
  );
}

function CalculateForm({ onCalculated }: { onCalculated: (run: BonusRun) => void }) {
  const rules = useBonusRules();
  const active = (rules.data ?? []).filter((rule) => rule.is_active);
  const [ruleId, setRuleId] = useState<number | null>(null);
  const rule: BonusRule | undefined = active.find((candidate) => candidate.id === ruleId) ?? active[0];
  const kind = rule?.definition?.period ?? "monthly";
  const periods = finishedPeriods(kind, lagosToday());
  const [periodStart, setPeriodStart] = useState<string>("");
  const chosenPeriod = periods.some((period) => period.start === periodStart) ? periodStart : periods[0]?.start;
  const calculate = useBonusMutation(bonusRequests.calculate);
  const { key, reset } = useIdempotencyKey();
  const [failure, setFailure] = useState<string | null>(null);

  if (rules.isPending) {
    return <Skeleton className="h-24 w-full" />;
  }

  if (active.length === 0) {
    return <Alert>Switch on a bonus rule (Rules) before calculating.</Alert>;
  }

  async function run() {
    if (!rule || !chosenPeriod) {
      return;
    }

    setFailure(null);

    try {
      const result = await calculate.mutateAsync({ ruleId: rule.id, periodStart: chosenPeriod, key });
      reset();
      onCalculated(result);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <div className="space-y-3 rounded-xl border bg-card p-4">
      <p className="font-medium">Calculate a finished period</p>
      <div className="flex flex-wrap items-end gap-3">
        <FormField id="calculate-rule" label="Rule">
          <NativeSelect id="calculate-rule" value={rule?.id ?? ""} onChange={(event) => setRuleId(Number(event.target.value))} className="w-64">
            {active.map((candidate) => (
              <option key={candidate.id} value={candidate.id}>
                {candidate.name}
              </option>
            ))}
          </NativeSelect>
        </FormField>
        <FormField id="calculate-period" label="Period">
          <NativeSelect id="calculate-period" value={chosenPeriod} onChange={(event) => setPeriodStart(event.target.value)} className="w-56">
            {periods.map((period) => (
              <option key={period.start} value={period.start}>
                {period.label}
              </option>
            ))}
          </NativeSelect>
        </FormField>
        <Button type="button" onClick={run} disabled={calculate.isPending}>
          {calculate.isPending ? "Calculating..." : "Calculate"}
        </Button>
      </div>
      {rule?.definition ? <p className="text-xs text-muted-foreground">{describeFormula(rule.definition)}. Calculating again replaces bonuses still waiting for approval; approved and paid ones stay.</p> : null}
      {failure ? <Alert variant="destructive">{failure}</Alert> : null}
    </div>
  );
}

function RunRow({ run, open, onOpen }: { run: BonusRunBrief; open: boolean; onOpen: () => void }) {
  const status = [run.calculated ? `${run.calculated} to approve` : null, run.approved ? `${run.approved} to pay` : null, run.paid ? `${run.paid} paid` : null].filter(Boolean).join(", ");

  return (
    <div className="flex flex-col gap-2 px-5 py-3.5 hover:bg-[#fbf8fd] sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0 space-y-0.5 text-sm">
        <p className="font-semibold">
          {run.period.label}, {run.rule.name}
        </p>
        <p className="text-xs text-muted-foreground">
          {status || "Nobody qualified"}. Calculated by {run.calculated_by}, {formatDateTime(run.calculated_at)}
          {run.inputs_changed > 0 ? ". Work changed since, calculate again" : ""}
        </p>
      </div>
      <div className="flex shrink-0 items-center gap-3">
        <span className="font-heading font-extrabold tabular-nums">{formatKobo(run.payable_kobo)}</span>
        <Button type="button" size="sm" variant="outline" aria-expanded={open} aria-label={`${open ? "Close" : "Open"} ${run.period.label}, ${run.rule.name}`} onClick={onOpen}>
          {open ? "Close" : "Open"}
        </Button>
      </div>
    </div>
  );
}

function RunDetail({ id }: { id: number }) {
  const auth = useAuth();
  const run = useBonusRun(id);
  const approveAll = useBonusMutation(bonusRequests.approveRun);
  const recalculate = useBonusMutation(bonusRequests.calculate);
  const { key, reset } = useIdempotencyKey();
  const [failure, setFailure] = useState<string | null>(null);

  if (run.isPending) {
    return <Skeleton className="m-3 h-40" />;
  }

  if (run.isError) {
    return (
      <Alert variant="destructive" className="m-3">
        {run.error.message}
      </Alert>
    );
  }

  const data = run.data;
  const selfCalculated = auth.me?.user.id === data.calculated_by_id;

  return (
    <div className="space-y-4 border-t bg-muted/30 p-3" data-testid="bonus-run">
      <p className="text-sm text-muted-foreground">
        {describeFormula(data.definition)} (version {data.version_no}). {data.lines.length} {data.lines.length === 1 ? "bonus" : "bonuses"}, {formatKobo(data.totals.payable_kobo)} payable.
      </p>
      {data.totals.inputs_changed > 0 ? (
        <Alert>
          Work in {data.period.label} changed after this was calculated. Calculate it again before approving.
          {auth.can("bonus.calculate") ? (
            <Button
              type="button"
              size="sm"
              className="ml-3"
              onClick={async () => {
                setFailure(null);

                try {
                  await recalculate.mutateAsync({ ruleId: data.rule.id, periodStart: data.period.start, key });
                  reset();
                } catch (error) {
                  setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
                }
              }}
            >
              Calculate again
            </Button>
          ) : null}
        </Alert>
      ) : null}
      {data.totals.calculated > 0 && auth.can("bonus.approve") && data.totals.inputs_changed === 0 ? (
        <div className="flex flex-wrap items-center gap-3">
          <ConfirmDialog
            trigger={`Approve all ${data.totals.calculated}`}
            triggerVariant="default"
            title={`Approve ${data.period.label}, ${data.rule.name}`}
            description={`${data.totals.calculated} bonuses become payable. A later correction to this period will not change them; it becomes an adjustment on the next period.`}
            confirmLabel="Approve all"
            onConfirm={async () => {
              await approveAll.mutateAsync({ id: data.id, key });
              reset();
            }}
          />
          {selfCalculated ? <p className="text-xs text-muted-foreground">You calculated this period. Unless you are the owner, someone else approves it.</p> : null}
        </div>
      ) : null}
      {failure ? <Alert variant="destructive">{failure}</Alert> : null}

      <ul className="space-y-2" aria-label="Bonuses">
        {data.lines.map((line) => (
          <li key={line.id}>
            <LineRow line={line} />
          </li>
        ))}
      </ul>

      {data.not_qualified.length > 0 ? (
        <div className="text-sm">
          <p className="font-medium">Did not qualify</p>
          <ul className="mt-1 space-y-0.5 text-muted-foreground">
            {data.not_qualified.map((person) => (
              <li key={person.employee_id}>
                {person.name}: {describeUnmet(person.unmet_minimums)}
              </li>
            ))}
          </ul>
        </div>
      ) : null}

      {data.voided.length > 0 ? (
        <details className="text-sm">
          <summary className="cursor-pointer">Voided ({data.voided.length})</summary>
          <ul className="mt-2 space-y-1 text-muted-foreground">
            {data.voided.map((line) => (
              <li key={line.id}>
                {line.employee.name}, {formatKobo(line.payable_kobo)}: voided by {line.voided_by}, &ldquo;{line.void_reason}&rdquo;
              </li>
            ))}
          </ul>
        </details>
      ) : null}
    </div>
  );
}

function LineRow({ line }: { line: BonusLine }) {
  const auth = useAuth();
  const [open, setOpen] = useState(false);
  const approve = useBonusMutation(bonusRequests.approve);
  const voidIt = useBonusMutation(bonusRequests.void);
  const { key, reset } = useIdempotencyKey();

  return (
    <div className="rounded-lg border bg-card p-3 text-sm" data-testid="bonus-line">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div className="min-w-0 space-y-0.5">
          <p className="flex flex-wrap items-center gap-2">
            <span className="font-medium">{line.employee.name}</span>
            <BonusStatusBadge status={line.status} />
            {line.approval_sod_exempt ? <span className="text-xs text-muted-foreground">Approved by the owner who calculated it (flagged)</span> : null}
          </p>
          <p className="text-xs text-muted-foreground">
            {formatBasisValue(line.basis, line.basis_value)}. Bonus {formatKobo(line.formula_kobo)}
            {line.adjustments_kobo !== 0 ? (
              <>
                , adjustments <SignedAmount kobo={line.adjustments_kobo} />
              </>
            ) : null}
            {line.carry_forward_kobo < 0 ? `, ${formatKobo(-line.carry_forward_kobo)} carried to the next period` : ""}
            {line.payment ? `. Paid ${formatBusinessDay(line.payment.paid_on)} by ${line.payment.method_label.toLowerCase()}${line.payment.reference ? `, ${line.payment.reference}` : ""}` : ""}
          </p>
        </div>
        <div className="flex shrink-0 flex-wrap items-center gap-2">
          <span className="font-semibold tabular-nums">{formatKobo(line.payable_kobo)}</span>
          {line.status === "calculated" && auth.can("bonus.approve") && !line.inputs_changed ? (
            <ConfirmDialog
              trigger="Approve"
              triggerVariant="default"
              title={`Approve ${line.employee.name}'s bonus`}
              description={line.payable_kobo === 0 ? "It pays nothing; approving closes it and carries any remainder to the next period." : `${formatKobo(line.payable_kobo)} becomes payable.`}
              confirmLabel="Approve"
              onConfirm={async () => {
                await approve.mutateAsync({ id: line.id, key });
                reset();
              }}
            />
          ) : null}
          {line.status === "approved" && auth.can("bonus.pay") ? <PayDialog line={line} /> : null}
          {(line.status === "calculated" || line.status === "approved") && auth.can("bonus.approve") ? (
            <ReasonDialog
              trigger="Void"
              title={`Void ${line.employee.name}'s bonus`}
              description="It will not be paid. Any adjustments it carried wait for the next calculation."
              confirmLabel="Void"
              destructive
              onConfirm={async (reason) => {
                await voidIt.mutateAsync({ id: line.id, reason, key });
                reset();
              }}
            />
          ) : null}
          <Button type="button" size="sm" variant="outline" aria-expanded={open} aria-label={`${open ? "Hide" : "Show"} how ${line.employee.name}'s bonus was worked out`} onClick={() => setOpen(!open)}>
            {open ? "Hide" : "How"}
          </Button>
        </div>
      </div>
      {open ? <LineDetail id={line.id} /> : null}
    </div>
  );
}

function LineDetail({ id }: { id: number }) {
  const line = useBonusLine(id);

  if (!line.data) {
    return <Skeleton className="mt-3 h-24 w-full" />;
  }

  return (
    <div className="mt-3 space-y-3 border-t pt-3" data-testid="bonus-line-detail">
      <FormulaSteps line={line.data} />
      {line.data.adjustments && line.data.adjustments.length > 0 ? <AdjustmentList adjustments={line.data.adjustments} /> : null}
      <BonusInputsTable line={line.data} />
    </div>
  );
}

function PayDialog({ line }: { line: BonusLine }) {
  const [open, setOpen] = useState(false);
  const [paidOn, setPaidOn] = useState(lagosToday());
  const [method, setMethod] = useState<"cash" | "transfer">("transfer");
  const [reference, setReference] = useState("");
  const [failure, setFailure] = useState<string | null>(null);
  const pay = useBonusMutation(bonusRequests.pay);
  const { key, reset } = useIdempotencyKey();

  async function confirm() {
    setFailure(null);

    try {
      await pay.mutateAsync({ id: line.id, paidOn, method, reference: reference.trim(), key });
      reset();
      setOpen(false);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger render={<Button size="sm" />}>Record payment</DialogTrigger>
      <DialogContent>
        <DialogTitle>Pay {line.employee.name}</DialogTitle>
        <DialogDescription>
          {formatKobo(line.payable_kobo)} for {line.period.label}, {line.rule.name}. A bonus is paid once, in full.
        </DialogDescription>
        <div className="mt-4 space-y-3">
          <FormField id={`pay-${line.id}-date`} label="Paid on">
            <Input id={`pay-${line.id}-date`} type="date" value={paidOn} max={lagosToday()} onChange={(event) => setPaidOn(event.target.value)} className="w-44" />
          </FormField>
          <FormField id={`pay-${line.id}-method`} label="Method">
            <NativeSelect id={`pay-${line.id}-method`} value={method} onChange={(event) => setMethod(event.target.value as "cash" | "transfer")} className="w-44">
              <option value="transfer">Transfer</option>
              <option value="cash">Cash</option>
            </NativeSelect>
          </FormField>
          <FormField id={`pay-${line.id}-reference`} label="Reference (optional)" hint="For example the transfer reference.">
            <Input id={`pay-${line.id}-reference`} value={reference} maxLength={100} onChange={(event) => setReference(event.target.value)} aria-describedby={`pay-${line.id}-reference-hint`} />
          </FormField>
          {failure ? <Alert variant="destructive">{failure}</Alert> : null}
        </div>
        <DialogFooter>
          <DialogClose render={<Button type="button" variant="outline" />}>Cancel</DialogClose>
          <Button type="button" disabled={pay.isPending || !paidOn} onClick={confirm}>
            {pay.isPending ? "Working..." : `Record ${formatKobo(line.payable_kobo)}`}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
