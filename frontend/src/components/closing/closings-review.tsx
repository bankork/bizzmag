"use client";

import { useState } from "react";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { ClosingHistory, ClosingLinesTable, ClosingStatusBadge, ClosingTransfers, Difference } from "@/components/closing/closing-figures";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Skeleton } from "@/components/ui/skeleton";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import { closingRequests, useClosing, useClosingMutation, useClosings, usePosTotal, type ClosingFilters } from "@/lib/api/reporting";
import type { ClosingBrief, ClosingStatus } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatBusinessDay, formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";

type Filter = "submitted" | "draft" | "approved" | "day";

/**
 * Admin › Closings (FR-CASH-008, FR-CASH-010, FR-CASH-011): everyone's end
 * of day with the discrepancies, approve or return with a reason, and the
 * day's POS total across everyone for a shared terminal. Only the owner
 * reopens an approved one. Nobody approves their own.
 */
export function ClosingsReview() {
  const [filter, setFilter] = useState<Filter>("submitted");
  const [day, setDay] = useState("");
  const [selected, setSelected] = useState<number | null>(null);
  const filters: ClosingFilters = filter === "day" ? { day: day || undefined } : { status: filter as ClosingStatus };
  const closings = useClosings(filters);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div className="space-y-1">
          <label htmlFor="closing-filter" className="text-sm">
            Show
          </label>
          <NativeSelect id="closing-filter" value={filter} onChange={(event) => setFilter(event.target.value as Filter)} className="w-56">
            <option value="submitted">Waiting for approval</option>
            <option value="draft">Not submitted yet</option>
            <option value="approved">Approved</option>
            <option value="day">One day</option>
          </NativeSelect>
        </div>
        {filter === "day" ? (
          <div className="space-y-1">
            <label htmlFor="closing-day" className="text-sm">
              Day
            </label>
            <Input id="closing-day" type="date" value={day} onChange={(event) => setDay(event.target.value)} className="w-44" />
          </div>
        ) : null}
      </div>

      {filter === "day" && day ? <PosTotal day={day} /> : null}

      {closings.isPending ? <Skeleton className="h-40 w-full" /> : null}
      {closings.isError ? <Alert variant="destructive">{closings.error.message}</Alert> : null}
      {closings.data?.length === 0 ? <p className="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground">Nothing here.</p> : null}

      {closings.data && closings.data.length > 0 ? (
        <ul className="divide-y rounded-xl border bg-card" aria-label="Closings">
          {closings.data.map((closing) => (
            <li key={closing.id}>
              <ClosingRow closing={closing} open={selected === closing.id} onOpen={() => setSelected(selected === closing.id ? null : closing.id)} />
              {selected === closing.id ? <ClosingDetail id={closing.id} /> : null}
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}

function ClosingRow({ closing, open, onOpen }: { closing: ClosingBrief; open: boolean; onOpen: () => void }) {
  return (
    <div className="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0 space-y-0.5 text-sm">
        <p className="flex flex-wrap items-center gap-2">
          <span className="font-medium">{closing.person.name}</span>
          <span className="text-muted-foreground">{formatBusinessDay(closing.business_day)}</span>
          <ClosingStatusBadge status={closing.status} />
        </p>
        <p className="text-xs text-muted-foreground">
          Expected {formatKobo(closing.expected_kobo)}
          {closing.submitted_at ? `. Submitted ${formatDateTime(closing.submitted_at)}` : ""}
          {closing.approved_by ? `. Approved by ${closing.approved_by}` : ""}
        </p>
      </div>
      <div className="flex shrink-0 items-center gap-3">
        {closing.discrepancy_kobo !== null ? <Difference kobo={closing.discrepancy_kobo} /> : <span className="text-xs text-muted-foreground">Not counted yet</span>}
        <Button type="button" size="sm" variant="outline" aria-expanded={open} onClick={onOpen}>
          {open ? "Close" : "Open"}
        </Button>
      </div>
    </div>
  );
}

function ClosingDetail({ id }: { id: number }) {
  const auth = useAuth();
  const closing = useClosing(id);
  const approve = useClosingMutation(closingRequests.approve);
  const returnIt = useClosingMutation(closingRequests.return);
  const reopen = useClosingMutation(closingRequests.reopen);
  const { key, reset } = useIdempotencyKey();

  if (closing.isPending) {
    return <Skeleton className="m-3 h-40" />;
  }

  if (closing.isError) {
    return <Alert variant="destructive" className="m-3">{closing.error.message}</Alert>;
  }

  const data = closing.data;
  const earlier = data.submissions.slice(0, -1);

  return (
    <div className="space-y-4 border-t bg-muted/30 p-3" data-testid="closing-detail">
      {data.event_count === 0 && data.status === "draft" ? <p className="text-sm text-muted-foreground">No money recorded yet.</p> : null}
      <ClosingLinesTable lines={data.lines} caption={`${data.person.name}, ${formatBusinessDay(data.business_day)}`} />
      {data.opening_float_kobo ? <p className="text-sm text-muted-foreground">Opening float {formatKobo(data.opening_float_kobo)}, taken off the cash count.</p> : null}
      {data.note ? <p className="text-sm">Note: {data.note}</p> : null}
      <ClosingTransfers transfers={data.transfers} />
      {earlier.length > 0 ? (
        <details className="text-sm">
          <summary className="cursor-pointer">Earlier submissions ({earlier.length})</summary>
          {earlier.map((submission) => (
            <div key={submission.submission_no} className="mt-2">
              <ClosingLinesTable lines={submission.lines} caption={`Submission ${submission.submission_no}`} />
            </div>
          ))}
        </details>
      ) : null}
      <ClosingHistory closing={data} />
      <div className="flex flex-wrap gap-2">
        {data.status === "submitted" ? (
          <>
            <ConfirmDialog
              trigger="Approve"
              triggerVariant="default"
              title={`Approve ${data.person.name}'s end of day`}
              description={data.discrepancy_kobo ? `It is ${formatKobo(data.discrepancy_kobo)} off. Approving keeps the difference on record.` : "Their figures match what the system expected."}
              confirmLabel="Approve"
              onConfirm={async () => {
                await approve.mutateAsync({ id, key });
                reset();
              }}
            />
            <ReasonDialog
              trigger="Return"
              triggerSize="default"
              title={`Return ${data.person.name}'s end of day`}
              description="It goes back to them as a Draft to count again. They can take money for that day again until they resubmit."
              confirmLabel="Return"
              onConfirm={async (reason) => {
                await returnIt.mutateAsync({ id, reason, key });
                reset();
              }}
            />
          </>
        ) : null}
        {data.status === "approved" && auth.can("closing.reopen") ? (
          <ReasonDialog
            trigger="Reopen"
            triggerSize="default"
            title={`Reopen ${data.person.name}'s end of day`}
            description="It goes back to them as a Draft. Use this only when the approved figures turn out to be wrong."
            confirmLabel="Reopen"
            destructive
            onConfirm={async (reason) => {
              await reopen.mutateAsync({ id, reason, key });
              reset();
            }}
          />
        ) : null}
      </div>
    </div>
  );
}

function PosTotal({ day }: { day: string }) {
  const total = usePosTotal(day);

  if (!total.data) {
    return null;
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>POS for {formatBusinessDay(day)}, everyone together</CardTitle>
        <CardDescription>Compare with the end-of-day slip of a terminal the desk shares.</CardDescription>
      </CardHeader>
      <CardContent className="grid gap-2 text-sm sm:grid-cols-3">
        <p>
          Expected <span className="block text-lg font-semibold tabular-nums">{formatKobo(total.data.expected_kobo)}</span>
        </p>
        <p>
          Declared so far <span className="block text-lg font-semibold tabular-nums">{formatKobo(total.data.declared_kobo)}</span>
        </p>
        <p>
          Submitted <span className="block text-lg font-semibold tabular-nums">{total.data.closings_submitted} of {total.data.closings_total}</span>
        </p>
      </CardContent>
    </Card>
  );
}
