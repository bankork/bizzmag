"use client";

import Link from "next/link";
import { useState } from "react";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { NativeSelect } from "@/components/ui/native-select";
import { Skeleton } from "@/components/ui/skeleton";
import { billRequests, useBillMutation, useExceptions, type ExceptionFilter } from "@/lib/api/billing";
import { formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";

/** A detail ends with a full stop, so what follows it reads as a new sentence. */
function sentence(text: string | null | undefined): string {
  const trimmed = (text ?? "").trim();

  return trimmed === "" || /[.!?]$/.test(trimmed) ? trimmed : `${trimmed}.`;
}

/**
 * Admin › Needs attention (DR-011, FR-DASH-011 to 016): late work or extra
 * requests on services not on the bill (R7, high priority), changed prices
 * (R8), bills finalised with an exception (R9), and from Phase 6 approved
 * over-limit discounts, removed items, reversals, refunds, end-of-day
 * differences and transfers not received. Marking one reviewed is a flag
 * only; it stays in the reports.
 */
export function ExceptionsList() {
  const [reviewed, setReviewed] = useState<ExceptionFilter>("no");
  const exceptions = useExceptions(reviewed);
  const review = useBillMutation(billRequests.review);

  return (
    <div className="space-y-4">
      <div className="flex items-center gap-2">
        <label htmlFor="exception-filter" className="text-sm">
          Show
        </label>
        <NativeSelect id="exception-filter" value={reviewed} onChange={(event) => setReviewed(event.target.value as ExceptionFilter)} className="w-44">
          <option value="no">Not reviewed yet</option>
          <option value="yes">Reviewed</option>
          <option value="all">All</option>
        </NativeSelect>
      </div>

      {exceptions.isError ? <Alert variant="destructive">{exceptions.error.message}</Alert> : null}
      {exceptions.isPending ? <Skeleton className="h-48 w-full" /> : null}

      {exceptions.data?.length === 0 ? <p className="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground">Nothing here.</p> : null}

      {exceptions.data && exceptions.data.length > 0 ? (
        <ul className="divide-y rounded-xl border bg-card" aria-label="Exceptions">
          {exceptions.data.map((row) => (
            <li key={`${row.subject_type}-${row.subject_id}`} className="flex flex-col gap-2 p-4 sm:flex-row sm:items-start sm:justify-between">
              <div className="min-w-0 space-y-1">
                <p className="flex flex-wrap items-center gap-2">
                  {row.high_priority ? <Badge variant="warning">High priority</Badge> : null}
                  <span className="font-medium">{row.label}</span>
                </p>
                <p className="text-sm">
                  {row.item_name ? `${row.item_name}. ` : ""}
                  {sentence(
                    [
                      row.detail,
                      row.new_price_kobo !== undefined && row.original_price_kobo !== undefined ? `(${formatKobo(row.original_price_kobo)} to ${formatKobo(row.new_price_kobo)})` : "",
                      row.code === "CAN" && typeof row.amount_kobo === "number" ? `(${formatKobo(row.amount_kobo)})` : "",
                    ]
                      .filter(Boolean)
                      .join(" "),
                  )}
                  {row.invoice_number ? ` Invoice ${row.invoice_number}.` : ""}
                </p>
                <p className="text-xs text-muted-foreground">
                  {row.order ? (
                    <Link href={`/desk/visit/?id=${row.order.id}`} className="underline-offset-4 hover:underline">
                      {row.order.customer_name}, {row.order.reference}
                    </Link>
                  ) : row.closing_id ? (
                    <Link href="/admin/closings/" className="underline-offset-4 hover:underline">
                      End of day
                    </Link>
                  ) : null}
                  {row.by ? ` · ${row.by}` : ""} · {formatDateTime(row.at)}
                </p>
                {row.review ? (
                  <p className="text-xs text-muted-foreground">
                    Reviewed by {row.review.by}, {formatDateTime(row.review.at)}
                    {row.review.note ? `: ${row.review.note}` : ""}
                  </p>
                ) : null}
              </div>
              {row.review === null ? (
                <ReasonDialog
                  trigger="Mark as reviewed"
                  title="Mark as reviewed"
                  description="This only records that you looked at it. Nothing on the visit or the bill changes."
                  confirmLabel="Mark as reviewed"
                  optional
                  onConfirm={(note) => review.mutateAsync({ subjectType: row.subject_type, subjectId: row.subject_id, note: note || null })}
                />
              ) : null}
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}
