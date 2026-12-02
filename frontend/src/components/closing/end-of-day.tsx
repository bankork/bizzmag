"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useMemo, useState } from "react";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { ClosingHistory, ClosingLinesTable, ClosingStatusBadge, ClosingTransfers, Difference } from "@/components/closing/closing-figures";
import { FormField, describedBy } from "@/components/shared/form-field";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { ApiError } from "@/lib/api/errors";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import { closingRequests, useClosingMutation, useMyClosing } from "@/lib/api/reporting";
import type { Closing, Declaration } from "@/lib/api/types";
import { formatBusinessDay, koboToNairaInput, parseNaira } from "@/lib/format";
import { formatKobo } from "@/lib/money";

type Form = { float: string; cash: string; pos: string; transfersConfirmed: boolean; note: string };

function formFrom(closing: Closing): Form {
  return {
    float: closing.opening_float_kobo === null ? "" : koboToNairaInput(closing.opening_float_kobo),
    cash: closing.declared_cash_kobo === null ? "" : koboToNairaInput(closing.declared_cash_kobo),
    pos: closing.declared_pos_kobo === null ? "" : koboToNairaInput(closing.declared_pos_kobo),
    transfersConfirmed: closing.transfers_confirmed,
    note: closing.note ?? "",
  };
}

/** Naira as typed, allowing a minus sign for a POS slip that ended below zero. */
function amount(input: string): number | null {
  const trimmed = input.trim();

  if (trimmed === "") {
    return null;
  }

  const negative = trimmed.startsWith("-");
  const kobo = parseNaira(negative ? trimmed.slice(1) : trimmed);

  return kobo === null ? Number.NaN : negative ? -kobo : kobo;
}

/**
 * Desk › End of day (SRS §4.16, §14.8): what the person should have, from
 * their own payments, reversals and refunds today, against what they count.
 * The difference shows as they type (the server works out the real one);
 * any difference needs a note. Submitting freezes the figures and stops
 * further money for the day until an approver returns it.
 */
export function EndOfDay() {
  const params = useSearchParams();
  const day = params.get("day") ?? undefined;
  const mine = useMyClosing(day);
  const closing = mine.data?.closing ?? null;

  return (
    <div className="space-y-4">
      {mine.isPending ? <Skeleton className="h-72 w-full" /> : null}
      {mine.isError ? <Alert variant="destructive">{mine.error.message}</Alert> : null}

      {mine.data && mine.data.earlier_drafts.length > 0 ? (
        <Alert variant="warning">
          Your end of day is not submitted for{" "}
          {mine.data.earlier_drafts.map((earlier, index) => (
            <span key={earlier}>
              {index > 0 ? ", " : ""}
              <Link href={`/desk/closing/?day=${earlier}`} className="font-medium underline underline-offset-4">
                {formatBusinessDay(earlier)}
              </Link>
            </span>
          ))}
          . Count and submit it so the owner can sign it off.
        </Alert>
      ) : null}

      {mine.data && closing === null ? (
        <Card>
          <CardHeader>
            <CardTitle>End of day, {formatBusinessDay(mine.data.business_day)}</CardTitle>
            <CardDescription>You have not taken or given back any money on this day, so there is nothing to close.</CardDescription>
          </CardHeader>
        </Card>
      ) : null}

      {closing ? <ClosingCard key={`${closing.id}-${closing.status}-${closing.submission_no}`} closing={closing} today={day === undefined} /> : null}
    </div>
  );
}

function ClosingCard({ closing, today }: { closing: Closing; today: boolean }) {
  const [form, setForm] = useState<Form>(() => formFrom(closing));
  const [version, setVersion] = useState(closing.version);
  const [failure, setFailure] = useState<string | null>(null);
  const [noteError, setNoteError] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);
  const { key, reset } = useIdempotencyKey();
  const save = useClosingMutation(closingRequests.save);
  const submit = useClosingMutation(closingRequests.submit);
  const editable = closing.status === "draft";
  const returned = editable && closing.history.at(-1)?.kind === "returned";
  const reopened = editable && closing.history.at(-1)?.kind === "reopened";

  const expected = useMemo(() => Object.fromEntries(closing.lines.map((line) => [line.method, line.expected_kobo])), [closing.lines]);
  const float = amount(form.float);
  const cash = amount(form.cash);
  const pos = amount(form.pos);
  const invalid = [float, cash, pos].some((value) => Number.isNaN(value)) || (cash !== null && cash < 0) || (float !== null && float < 0);
  const cashDifference = cash === null || Number.isNaN(cash) ? null : cash - (float && !Number.isNaN(float) ? float : 0) - (expected.cash ?? 0);
  const posDifference = pos === null || Number.isNaN(pos) ? null : pos - (expected.pos ?? 0);
  const hasDifference = (cashDifference !== null && cashDifference !== 0) || (posDifference !== null && posDifference !== 0) || (closing.transfers.length > 0 && !form.transfersConfirmed);

  function declaration(): Declaration {
    return {
      version,
      opening_float_kobo: float === null || Number.isNaN(float) ? null : float,
      declared_cash_kobo: cash === null || Number.isNaN(cash) ? null : cash,
      declared_pos_kobo: pos === null || Number.isNaN(pos) ? null : pos,
      transfers_confirmed: form.transfersConfirmed,
      note: form.note.trim() === "" ? null : form.note.trim(),
    };
  }

  function update(change: Partial<Form>) {
    setForm((current) => ({ ...current, ...change }));
    setSaved(false);
    setFailure(null);
  }

  async function saveForLater() {
    setFailure(null);

    try {
      const result = await save.mutateAsync({ id: closing.id, declaration: declaration() });
      setVersion(result.version);
      setSaved(true);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Your figures could not be saved. Please try again.");
    }
  }

  async function submitDay() {
    setNoteError(null);

    if (invalid) {
      throw new ApiError({ status: 422, code: "VALIDATION_FAILED", message: "Enter the amounts in naira, for example 48,000." });
    }

    try {
      await submit.mutateAsync({ id: closing.id, declaration: declaration(), key });
      reset();
    } catch (error) {
      if (error instanceof ApiError && error.code === "DISCREPANCY_NOTE_REQUIRED") {
        setNoteError("Say what happened, for example \"gave ₦2,000 change twice\".");
      }

      throw error;
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex flex-wrap items-center gap-2">
          End of day, {formatBusinessDay(closing.business_day)} <ClosingStatusBadge status={closing.status} />
        </CardTitle>
        <CardDescription>
          {editable
            ? "Count the cash in your drawer, read the POS end-of-day slip, and check your transfers."
            : closing.status === "submitted"
              ? "Submitted. You cannot record more money for this day unless an approver returns it to you."
              : `Approved by ${closing.approved_by ?? "an approver"}. This day is closed.`}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-5">
        {returned ? <Alert variant="warning">Returned to you: {closing.history.at(-1)?.reason}. Correct your figures and submit again.</Alert> : null}
        {reopened ? <Alert variant="warning">Reopened by the owner: {closing.history.at(-1)?.reason}</Alert> : null}

        {editable ? (
          <div className="grid gap-5 lg:grid-cols-2">
            <div className="space-y-4">
              <p className="text-sm">
                The system expects{" "}
                <span className="font-semibold tabular-nums" data-testid="expected-cash">
                  {formatKobo(expected.cash ?? 0)}
                </span>{" "}
                in cash,{" "}
                <span className="font-semibold tabular-nums" data-testid="expected-pos">
                  {formatKobo(expected.pos ?? 0)}
                </span>{" "}
                by POS and{" "}
                <span className="font-semibold tabular-nums" data-testid="expected-transfer">
                  {formatKobo(expected.transfer ?? 0)}
                </span>{" "}
                by transfer, from your {closing.event_count} payment
                {closing.event_count === 1 ? "" : "s"}, reversals and refunds.
              </p>
              <FormField id="closing-float" label="Opening float (₦, optional)" hint="Cash that was in the drawer before the first customer. It is taken off your count.">
                <Input id="closing-float" inputMode="decimal" value={form.float} aria-describedby={describedBy("closing-float", "hint")} onChange={(event) => update({ float: event.target.value })} />
              </FormField>
              <FormField id="closing-cash" label="Cash counted (₦)" hint="Everything in the drawer now, float included.">
                <Input id="closing-cash" inputMode="decimal" value={form.cash} aria-describedby={describedBy("closing-cash", "hint")} onChange={(event) => update({ cash: event.target.value })} />
              </FormField>
              {cashDifference !== null ? (
                <p className="text-sm" data-testid="cash-difference">
                  Cash: <Difference kobo={cashDifference} />
                </p>
              ) : null}
              <FormField id="closing-pos" label="POS slip total (₦)" hint="From the terminal's end-of-day (settlement) slip. Enter 0 if you took no POS payments.">
                <Input id="closing-pos" inputMode="decimal" value={form.pos} aria-describedby={describedBy("closing-pos", "hint")} onChange={(event) => update({ pos: event.target.value })} />
              </FormField>
              {posDifference !== null ? (
                <p className="text-sm">
                  POS: <Difference kobo={posDifference} />
                </p>
              ) : null}
            </div>
            <div className="space-y-4">
              <div className="space-y-2">
                <p className="text-sm font-medium">Your transfers today</p>
                <ClosingTransfers transfers={closing.transfers} />
                {closing.transfers.length > 0 ? (
                  <label className="flex items-start gap-2 text-sm">
                    <input type="checkbox" className="mt-1" checked={form.transfersConfirmed} onChange={(event) => update({ transfersConfirmed: event.target.checked })} />
                    <span>This list is right. If a customer said they sent money that is not here, or something here was not sent, say so in the note.</span>
                  </label>
                ) : null}
              </div>
              <FormField id="closing-note" label={hasDifference ? "Note (needed when your figures differ)" : "Note (optional)"} error={noteError ?? undefined}>
                <Textarea id="closing-note" rows={3} maxLength={1000} value={form.note} aria-describedby={noteError ? describedBy("closing-note", "error") : undefined} onChange={(event) => update({ note: event.target.value })} />
              </FormField>
            </div>
          </div>
        ) : (
          <div className="space-y-4">
            <ClosingLinesTable lines={closing.lines} caption="Your end of day" />
            {closing.opening_float_kobo ? <p className="text-sm text-muted-foreground">Opening float {formatKobo(closing.opening_float_kobo)}, taken off the cash count.</p> : null}
            {closing.note ? <p className="text-sm">Note: {closing.note}</p> : null}
            <ClosingTransfers transfers={closing.transfers} />
          </div>
        )}

        <ClosingHistory closing={closing} />

        {failure ? <Alert variant="destructive">{failure}</Alert> : null}
        {saved ? <p className="text-sm text-muted-foreground">Saved. You can come back and submit later.</p> : null}

        {editable ? (
          <div className="flex flex-wrap gap-2">
            <ConfirmDialog
              trigger="Submit end of day"
              triggerVariant="default"
              title={`Submit your end of day for ${formatBusinessDay(closing.business_day)}?`}
              description={today ? "After this you cannot take or give back money today unless an approver returns it to you." : "This closes the day. An approver checks it next."}
              confirmLabel="Submit"
              onConfirm={submitDay}
            />
            <Button type="button" variant="outline" disabled={save.isPending || invalid} onClick={() => void saveForLater()}>
              {save.isPending ? "Saving..." : "Save for later"}
            </Button>
          </div>
        ) : null}
      </CardContent>
    </Card>
  );
}
