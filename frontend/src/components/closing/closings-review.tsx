"use client";

import { useState } from "react";
import { MoonStar } from "lucide-react";
import { cn } from "cn";
import { ClosingHistory, ClosingLinesTable, ClosingTransfers } from "@/components/closing/closing-figures";
import { Pager, usePaging } from "@/components/shared/data-table";
import { EmptyState, initials, StatCard, StatGrid, UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { useToast } from "@/components/shared/toast";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { ApiError } from "@/lib/api/errors";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import { closingRequests, useClosing, useClosingMutation, useClosings, usePosTotal, type ClosingCounts, type ClosingFilters } from "@/lib/api/reporting";
import type { ClosingBrief, ClosingStatus } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatBusinessDay, formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";

type Filter = "submitted" | "draft" | "approved" | "day";

const FILTERS: { key: Filter; label: string; count?: keyof ClosingCounts }[] = [
  { key: "submitted", label: "Waiting for approval", count: "submitted" },
  { key: "draft", label: "Not submitted yet", count: "draft" },
  { key: "approved", label: "Approved", count: "approved" },
  { key: "day", label: "One day" },
];

const STATUS: Record<ClosingStatus, { label: string; className: string }> = {
  submitted: { label: "Waiting", className: "bg-warning-soft text-warning" },
  draft: { label: "Not submitted", className: "bg-danger-soft text-[#a1202a]" },
  approved: { label: "Approved", className: "bg-success-soft text-success" },
};

/**
 * Admin › Closings (FR-CASH-008, FR-CASH-010, FR-CASH-011, the bizzmag
 * design): each cashier counts what they took, bizzmag compares it with
 * what was recorded, and an approver approves the result or asks for a
 * recount. The list sits beside the one being looked at. Only the owner
 * reopens an approved one. Nobody approves their own.
 */
export function ClosingsReview() {
  const [filter, setFilter] = useState<Filter>("submitted");
  const [day, setDay] = useState("");
  const [selected, setSelected] = useState<number | null>(null);
  const paging = usePaging();
  const filters: ClosingFilters = filter === "day" ? { day: day || undefined } : { status: filter as ClosingStatus };
  const closings = useClosings(filters, paging.query);
  const rows = closings.data?.items;
  const counts = closings.data?.counts;
  const summary = closings.data?.summary;
  const current = selected ?? rows?.[0]?.id ?? null;

  return (
    <div className="flex flex-col gap-[22px]">
      <StatGrid label="Figures">
        <StatCard label="Waiting for you" value={counts?.submitted ?? "-"} note="Submitted, not approved" featured />
        <StatCard label="Not submitted" value={counts?.overdue ?? "-"} note="From earlier days, still a draft" tone={counts?.overdue ? "warning" : undefined} />
        <StatCard
          label="Net difference, 7 days"
          value={summary ? signed(summary.net_difference_kobo) : "-"}
          note={summary ? (summary.short + summary.over === 0 ? "Every count matched" : `${summary.short} short, ${summary.over} over`) : " "}
        />
        <StatCard label="Matched first time" value={summary?.matched_first_time_percent != null ? `${summary.matched_first_time_percent}%` : "None yet"} note="Of closings approved this month" />
      </StatGrid>

      <div className="flex flex-wrap items-start gap-5">
        <section aria-label="Closings list" className="min-w-0 flex-[1_1_360px] overflow-hidden rounded-[18px] border bg-card">
          <div className="px-3.5">
            <UnderlineTabs label="Show">
              {FILTERS.map((tab) => (
                <UnderlineTab
                  key={tab.key}
                  active={filter === tab.key}
                  count={tab.count ? counts?.[tab.count] : undefined}
                  className="px-2.5 text-[13px]"
                  onClick={() => {
                    setFilter(tab.key);
                    setSelected(null);
                    paging.reset();
                  }}
                >
                  {tab.label}
                </UnderlineTab>
              ))}
            </UnderlineTabs>
          </div>

          {filter === "day" ? (
            <div className="flex flex-col gap-1.5 border-b px-4 py-3">
              <label htmlFor="closing-day" className="text-[13px] font-semibold">
                Day
              </label>
              <Input
                id="closing-day"
                type="date"
                value={day}
                onChange={(event) => {
                  setDay(event.target.value);
                  setSelected(null);
                  paging.reset();
                }}
                className="w-48"
              />
              {day ? <PosTotal day={day} /> : null}
            </div>
          ) : null}

          {closings.isPending ? (
            <div className="flex flex-col gap-2 p-3.5">
              {Array.from({ length: 4 }, (_, index) => (
                <Skeleton key={index} className="h-14" />
              ))}
            </div>
          ) : null}
          {closings.isError ? (
            <Alert variant="destructive" className="m-3.5">
              {closings.error.message}
            </Alert>
          ) : null}
          {rows?.length === 0 ? (
            <div className="p-3.5">
              <EmptyState icon={MoonStar} title="Nothing here">
                {filter === "submitted" ? "No end of day is waiting for approval." : "No end of day in this view."}
              </EmptyState>
            </div>
          ) : null}

          {rows && rows.length > 0 ? (
            <ul aria-label="Closings" className={cn(closings.isPlaceholderData && "opacity-60")}>
              {rows.map((closing) => (
                <li key={closing.id}>
                  <ClosingRow closing={closing} current={current === closing.id} onPick={() => setSelected(closing.id)} />
                </li>
              ))}
            </ul>
          ) : null}
          <div className="border-t px-4 py-3">
            <Pager pagination={closings.data?.pagination} onPage={paging.onPage} noun="closing" />
          </div>
        </section>

        <div className="min-w-0 flex-[999_1_520px]">{current !== null ? <ClosingDetail id={current} /> : null}</div>
      </div>
    </div>
  );
}

function ClosingRow({ closing, current, onPick }: { closing: ClosingBrief; current: boolean; onPick: () => void }) {
  const difference = closing.discrepancy_kobo;

  return (
    <button
      type="button"
      onClick={onPick}
      aria-current={current ? "true" : undefined}
      className={cn("flex w-full items-center gap-3 border-t border-[#f3eff6] p-3.5 text-left first:border-t-0 hover:bg-[#fbf8fd]", current && "bg-[#f3eef7] shadow-[inset_3px_0_0_var(--primary)] hover:bg-[#f3eef7]")}
    >
      <span className="flex size-[38px] shrink-0 items-center justify-center rounded-full bg-info-soft text-xs font-bold text-info">{initials(closing.person.name)}</span>
      <span className="min-w-0 flex-1">
        <span className="block truncate font-semibold">{formatBusinessDay(closing.business_day)}</span>
        <span className="block truncate text-xs text-muted-foreground">{closing.person.name}</span>
      </span>
      <span className="flex shrink-0 flex-col items-end gap-1">
        <span className={cn("text-[13px] font-bold tabular-nums", difference === null ? "text-[#a1202a]" : difference < 0 ? "text-[#a1202a]" : difference > 0 ? "text-warning" : "text-success")}>
          {difference === null ? "Not counted" : differenceText(difference)}
        </span>
        <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap", STATUS[closing.status].className)}>{STATUS[closing.status].label}</span>
      </span>
    </button>
  );
}

function ClosingDetail({ id }: { id: number }) {
  const auth = useAuth();
  const toast = useToast();
  const closing = useClosing(id);
  const approve = useClosingMutation(closingRequests.approve);
  const returnIt = useClosingMutation(closingRequests.return);
  const reopen = useClosingMutation(closingRequests.reopen);
  const { key, reset } = useIdempotencyKey();
  const [failure, setFailure] = useState<string | null>(null);

  if (closing.isPending) {
    return <Skeleton className="h-96 rounded-[18px]" />;
  }

  if (closing.isError) {
    return <Alert variant="destructive">{closing.error.message}</Alert>;
  }

  const data = closing.data;
  const earlier = data.submissions.slice(0, -1);
  const first = data.person.name.split(/\s+/)[0];
  const difference = data.discrepancy_kobo;

  async function approveIt() {
    setFailure(null);

    try {
      await approve.mutateAsync({ id, key });
      reset();
      toast(`Approved. ${first} is told`);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <section aria-labelledby="closing-title" className="overflow-hidden rounded-[18px] border bg-card" data-testid="closing-detail">
      <div className="flex flex-wrap items-start justify-between gap-3.5 border-b px-[22px] py-5">
        <div className="min-w-0">
          <p className="text-xs text-muted-foreground">
            {data.person.name} · {data.submitted_at ? `submitted ${formatDateTime(data.submitted_at)}` : "not submitted yet"}
          </p>
          <h2 id="closing-title" className="mt-0.5 font-heading text-[22px] font-extrabold">
            {formatBusinessDay(data.business_day)}
          </h2>
        </div>
        <span className={cn("rounded-full px-2.5 py-1 text-xs font-semibold", STATUS[data.status].className)}>{data.status_label}</span>
      </div>

      <div className="flex flex-col gap-[18px] px-[22px] py-5">
        {data.event_count === 0 && data.status === "draft" ? <p className="text-sm text-muted-foreground">No money recorded yet.</p> : null}

        <div className="overflow-hidden rounded-[14px] border">
          <ClosingLinesTable lines={data.lines} caption="Expected and counted" />
        </div>
        {data.opening_float_kobo ? <p className="text-sm text-muted-foreground">Opening float {formatKobo(data.opening_float_kobo)}, taken off the cash count.</p> : null}

        <div className="grid gap-4 sm:grid-cols-2">
          <div className="rounded-[14px] border border-[#efe0bc] bg-[#faf6ec] p-3.5">
            <p className="text-xs font-bold text-[#6e5214]">Cashier&apos;s note</p>
            <p className="mt-1 text-[#3d3342]">{data.note ? <>&ldquo;{data.note}&rdquo;</> : <span className="text-muted-foreground">No note.</span>}</p>
          </div>
          <div className="rounded-[14px] bg-[#faf8fc] p-3.5">
            <p className="mb-2 text-xs font-bold text-muted-foreground">Bank transfers that day</p>
            <ClosingTransfers transfers={data.transfers} />
          </div>
        </div>

        {earlier.length > 0 ? (
          <details className="rounded-[14px] border p-3.5 text-sm">
            <summary className="cursor-pointer font-semibold">Earlier submissions ({earlier.length})</summary>
            {earlier.map((submission) => (
              <div key={submission.submission_no} className="mt-3">
                <ClosingLinesTable lines={submission.lines} caption={`Submission ${submission.submission_no}`} />
              </div>
            ))}
          </details>
        ) : null}
        <ClosingHistory closing={data} />

        {data.status === "draft" && data.submitted_at === null ? (
          <p role="status" className="rounded-xl bg-danger-soft px-3.5 py-3 text-[13px] text-[#8e1b23]">
            <strong>Not submitted.</strong> {first} has not counted this day&apos;s till yet.
          </p>
        ) : null}
        {failure ? <Alert variant="destructive">{failure}</Alert> : null}

        {data.status === "submitted" ? (
          <div className="flex flex-wrap justify-end gap-2.5">
            <ReasonDialog
              trigger="Ask to recount"
              triggerSize="lg"
              title="Ask for a recount"
              description={`The closing goes back to ${first} as a draft. Say what to check. They can take money for that day again until they resubmit.`}
              confirmLabel="Send back"
              onConfirm={async (reason) => {
                await returnIt.mutateAsync({ id, reason, key });
                reset();
                toast(`Sent back to ${first}`);
              }}
            />
            <Button type="button" size="lg" className="px-5" onClick={approveIt} disabled={approve.isPending}>
              {approve.isPending ? "Approving..." : difference ? `Approve, ${differenceText(difference)}` : "Approve"}
            </Button>
          </div>
        ) : null}
        {data.status === "approved" && auth.can("closing.reopen") ? (
          <div className="flex justify-end">
            <ReasonDialog
              trigger="Reopen"
              triggerSize="lg"
              title={`Reopen ${data.person.name}'s end of day`}
              description="It goes back to them as a Draft. Use this only when the approved figures turn out to be wrong."
              confirmLabel="Reopen"
              destructive
              onConfirm={async (reason) => {
                await reopen.mutateAsync({ id, reason, key });
                reset();
                toast("Reopened");
              }}
            />
          </div>
        ) : null}
      </div>
    </section>
  );
}

function PosTotal({ day }: { day: string }) {
  const total = usePosTotal(day);

  if (!total.data) {
    return null;
  }

  return (
    <dl className="mt-2 grid grid-cols-3 gap-2 rounded-xl bg-[#faf8fc] p-3 text-xs">
      <div>
        <dt className="text-muted-foreground">POS expected</dt>
        <dd className="text-sm font-semibold tabular-nums">{formatKobo(total.data.expected_kobo)}</dd>
      </div>
      <div>
        <dt className="text-muted-foreground">Declared so far</dt>
        <dd className="text-sm font-semibold tabular-nums">{formatKobo(total.data.declared_kobo)}</dd>
      </div>
      <div>
        <dt className="text-muted-foreground">Submitted</dt>
        <dd className="text-sm font-semibold tabular-nums">
          {total.data.closings_submitted} of {total.data.closings_total}
        </dd>
      </div>
    </dl>
  );
}

/** "-₦2,000.00 short", "+₦500.00 over" or "Matched". */
function differenceText(kobo: number): string {
  return kobo === 0 ? "Matched" : `${kobo > 0 ? "+" : ""}${formatKobo(kobo)} ${kobo < 0 ? "short" : "over"}`;
}

function signed(kobo: number): string {
  return `${kobo > 0 ? "+" : ""}${formatKobo(kobo)}`;
}
