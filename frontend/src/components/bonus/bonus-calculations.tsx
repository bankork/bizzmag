"use client";

import { useState } from "react";
import { Gift } from "lucide-react";
import { cn } from "cn";
import { Pager, usePaging } from "@/components/shared/data-table";
import { EmptyState, StatCard, StatGrid } from "@/components/shared/kit";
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
    <section aria-labelledby="calculate-title" className="rounded-[18px] border bg-card">
      <div className="border-b border-[#f3eff6] px-5 py-4">
        <h2 id="calculate-title" className="font-heading text-[17px] font-bold">
          Calculate a finished period
        </h2>
        <p className="text-[13px] text-muted-foreground">Pick a rule and a period that has ended. Calculating again replaces bonuses still waiting for approval; approved and paid ones stay.</p>
      </div>
      <div className="flex flex-col gap-3 px-5 py-4">
        <div className="grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
          <FormField id="calculate-rule" label="Rule">
            <NativeSelect id="calculate-rule" value={rule?.id ?? ""} onChange={(event) => setRuleId(Number(event.target.value))}>
              {active.map((candidate) => (
                <option key={candidate.id} value={candidate.id}>
                  {candidate.name}
                </option>
              ))}
            </NativeSelect>
          </FormField>
          <FormField id="calculate-period" label="Period">
            <NativeSelect id="calculate-period" value={chosenPeriod} onChange={(event) => setPeriodStart(event.target.value)}>
              {periods.map((period) => (
                <option key={period.start} value={period.start}>
                  {period.label}
                </option>
              ))}
            </NativeSelect>
          </FormField>
          <Button type="button" onClick={run} disabled={calculate.isPending} className="h-11 px-6">
            {calculate.isPending ? "Calculating..." : "Calculate"}
          </Button>
        </div>
        {rule?.definition ? (
          <p className="rounded-[10px] bg-[#faf6ec] px-3 py-2.5 text-[13px] text-[#6e5214]">
            <span className="font-semibold">{rule.name}:</span> {describeFormula(rule.definition)}.
          </p>
        ) : null}
        {failure ? <Alert variant="destructive">{failure}</Alert> : null}
      </div>
    </section>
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
        <span className="font-heading text-lg font-extrabold tabular-nums">{formatKobo(run.payable_kobo)}</span>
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
  const paidCount = data.lines.filter((line) => line.status === "paid").length;
  const approvedCount = data.lines.filter((line) => line.status === "approved").length;
  const step = data.totals.calculated > 0 ? 1 : approvedCount > 0 ? 2 : 3;
  const steps = [
    { label: "Calculated", note: `${data.lines.length} ${data.lines.length === 1 ? "bonus" : "bonuses"} worked out` },
    { label: "Checked and approved", note: data.totals.calculated > 0 ? `${data.totals.calculated} waiting for you` : "All approved" },
    { label: "Paid", note: `${paidCount} of ${data.lines.length} paid` },
  ];

  return (
    <div className="flex flex-col gap-5 border-t bg-[#faf8fc] p-5" data-testid="bonus-run">
      <p className="text-sm text-muted-foreground">
        {describeFormula(data.definition)} (version {data.version_no}). {data.lines.length} {data.lines.length === 1 ? "bonus" : "bonuses"}, {formatKobo(data.totals.payable_kobo)} payable.
      </p>

      <ol aria-label="Steps" className="grid grid-cols-3 gap-2.5">
        {steps.map((item, index) => {
          const done = index + 1 < step || (index === 2 && paidCount === data.lines.length && data.lines.length > 0);
          const current = index + 1 === step && !done;

          return (
            <li key={item.label} aria-current={current ? "step" : undefined} className="flex flex-col gap-2">
              <span className={cn("h-1 rounded-full", done ? "bg-primary" : current ? "bg-gold" : "bg-[#efe8f4]")} />
              <span className={cn("text-[13px] font-semibold", current && "text-[#7a5a12]")}>
                {done ? "Done: " : `${index + 1}. `}
                {item.label}
              </span>
              <span className="text-xs text-muted-foreground">{item.note}</span>
            </li>
          );
        })}
      </ol>

      <StatGrid label="Figures">
        <StatCard label="Bonus total" value={formatKobo(data.totals.payable_kobo)} note={`${data.period.label}, ${data.rule.name}`} featured />
        <StatCard label="People" value={data.lines.length} note={data.not_qualified.length > 0 ? `${data.not_qualified.length} did not qualify` : "Everyone qualified"} />
        <StatCard label="To approve" value={data.totals.calculated} note="Nothing is paid without approval" />
        <StatCard label="To pay" value={approvedCount} note={`${paidCount} paid already`} />
      </StatGrid>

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
        <div className="flex flex-wrap items-center justify-end gap-3">
          {selfCalculated ? <p className="text-xs text-muted-foreground">You calculated this period. Unless you are the owner, someone else approves it.</p> : null}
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
        </div>
      ) : null}
      {failure ? <Alert variant="destructive">{failure}</Alert> : null}

      <div className="overflow-hidden rounded-[18px] border bg-card">
        <div className="overflow-x-auto">
          <table className="w-full min-w-[900px] text-sm" aria-label="Bonus per person">
            <thead>
              <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
                <th scope="col" className="py-3 pr-3 pl-5">
                  Name
                </th>
                <th scope="col" className="w-[140px] p-3 text-right">
                  Counted on
                </th>
                <th scope="col" className="w-[120px] p-3 text-right">
                  Rule bonus
                </th>
                <th scope="col" className="w-[120px] p-3 text-right">
                  Adjustments
                </th>
                <th scope="col" className="w-[120px] p-3 text-right">
                  Total
                </th>
                <th scope="col" className="w-[150px] p-3">
                  Status
                </th>
                <th scope="col" className="w-[250px] py-3 pr-5 pl-3">
                  <span className="sr-only">Actions</span>
                </th>
              </tr>
            </thead>
            {data.lines.map((line) => (
              <LineRow key={line.id} line={line} />
            ))}
          </table>
        </div>
      </div>

      {data.not_qualified.length > 0 ? (
        <div className="rounded-[14px] bg-card p-4 text-sm">
          <p className="font-semibold">Did not qualify</p>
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
    <tbody data-testid="bonus-line" className="border-t border-[#f3eff6]">
      <tr className="align-middle hover:bg-[#fbf8fd]">
        <td className="py-3 pr-3 pl-5">
          <span className="block font-semibold">{line.employee.name}</span>
          <span className="block text-xs text-muted-foreground">
            {line.carry_forward_kobo < 0 ? `${formatKobo(-line.carry_forward_kobo)} carried to the next period. ` : ""}
            {line.payment ? `Paid ${formatBusinessDay(line.payment.paid_on)} by ${line.payment.method_label.toLowerCase()}${line.payment.reference ? `, ${line.payment.reference}` : ""}` : line.approval_sod_exempt ? "Approved by the owner who calculated it (flagged)" : ""}
          </span>
        </td>
        <td className="p-3 text-right tabular-nums">{formatBasisValue(line.basis, line.basis_value)}</td>
        <td className="p-3 text-right tabular-nums">{formatKobo(line.formula_kobo)}</td>
        <td className="p-3 text-right">{line.adjustments_kobo !== 0 ? <SignedAmount kobo={line.adjustments_kobo} /> : <span className="text-muted-foreground">None</span>}</td>
        <td className="p-3 text-right font-extrabold tabular-nums">{formatKobo(line.payable_kobo)}</td>
        <td className="p-3">
          <BonusStatusBadge status={line.status} />
        </td>
        <td className="py-3 pr-5 pl-3">
          <div className="flex flex-wrap items-center justify-end gap-1.5">
            {line.status === "calculated" && auth.can("bonus.approve") && !line.inputs_changed ? (
              <ConfirmDialog
                trigger="Approve"
                triggerVariant="default"
                triggerSize="sm"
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
        </td>
      </tr>
      {open ? (
        <tr>
          <td colSpan={7} className="bg-[#faf8fc] px-5 pb-4">
            <LineDetail id={line.id} />
          </td>
        </tr>
      ) : null}
    </tbody>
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
        <DialogDescription>A bonus is paid once, in full. It is recorded with who paid it and when.</DialogDescription>
        <div className="mt-4 flex flex-col gap-4">
          <div className="flex items-center justify-between gap-3 rounded-[14px] bg-[#faf6ec] px-4 py-3">
            <div className="min-w-0">
              <p className="text-xs text-[#6e5214]">
                {line.period.label}, {line.rule.name}
              </p>
              <p className="font-semibold">To pay</p>
            </div>
            <p className="font-heading text-2xl font-extrabold text-[#7a5a12] tabular-nums">{formatKobo(line.payable_kobo)}</p>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField id={`pay-${line.id}-date`} label="Paid on">
              <Input id={`pay-${line.id}-date`} type="date" value={paidOn} max={lagosToday()} onChange={(event) => setPaidOn(event.target.value)} />
            </FormField>
            <FormField id={`pay-${line.id}-method`} label="Method">
              <NativeSelect id={`pay-${line.id}-method`} value={method} onChange={(event) => setMethod(event.target.value as "cash" | "transfer")}>
                <option value="transfer">Transfer</option>
                <option value="cash">Cash</option>
              </NativeSelect>
            </FormField>
          </div>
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
