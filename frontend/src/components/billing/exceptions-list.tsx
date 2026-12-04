"use client";

import Link from "next/link";
import { useState } from "react";
import { Check, X } from "lucide-react";
import { cn } from "cn";
import { Pager, usePaging } from "@/components/shared/data-table";
import { StatCard, StatGrid, UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { useToast } from "@/components/shared/toast";
import { useNow } from "@/components/visits/visit-board";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from "@/components/ui/dialog";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { billRequests, useBillMutation, useExceptions, type ExceptionFilter, type ExceptionGroup } from "@/lib/api/billing";
import { ApiError } from "@/lib/api/errors";
import type { ExceptionRow } from "@/lib/api/types";
import { useAreaLinks } from "@/lib/area-links";
import { formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { timeOpen } from "@/lib/visits";

type Tab = "open" | "high" | "bills" | "money" | "done";

const TABS: { key: Tab; label: string; reviewed: ExceptionFilter; group: ExceptionGroup; count: "to_review" | "high" | "bills" | "money" | "reviewed" }[] = [
  { key: "open", label: "To review", reviewed: "no", group: "all", count: "to_review" },
  { key: "high", label: "High priority", reviewed: "no", group: "high", count: "high" },
  { key: "bills", label: "Bills", reviewed: "no", group: "bills", count: "bills" },
  { key: "money", label: "Money and closings", reviewed: "no", group: "money", count: "money" },
  { key: "done", label: "Reviewed", reviewed: "yes", group: "all", count: "reviewed" },
];

const BILL_CODES = ["R7", "R8", "R9", "DSC", "CAN"];

/** The chip colour for each kind: red for exceptions, plum for bill changes, blue for money back, amber for closings and transfers. */
const TONE: Record<string, string> = {
  R7: "bg-danger-soft text-[#a1202a]",
  R9: "bg-danger-soft text-[#a1202a]",
  R8: "bg-[#f3eef7] text-primary",
  DSC: "bg-[#f3eef7] text-primary",
  CAN: "bg-[#f3eef7] text-primary",
  REF: "bg-info-soft text-info",
  REV: "bg-info-soft text-info",
  CLS: "bg-warning-soft text-warning",
  TRF: "bg-warning-soft text-warning",
};

/**
 * Admin › Review queue (DR-011, FR-DASH-011 to 016, the bizzmag design):
 * things that already happened and deserve a second look. Late work or
 * extra requests on services not on the bill (R7, high priority), changed
 * prices (R8), bills finalised with an exception (R9), approved over-limit
 * discounts, removed items, reversals, refunds, end-of-day differences and
 * transfers not received. Marking one reviewed is a flag only; it stays in
 * the reports.
 */
export function ExceptionsList() {
  const now = useNow();
  const toast = useToast();
  const [tab, setTab] = useState<Tab>("open");
  const [selected, setSelected] = useState<ExceptionRow[]>([]);
  const [open, setOpen] = useState<ExceptionRow | null>(null);
  const [bulkBusy, setBulkBusy] = useState(false);
  const paging = usePaging();
  const current = TABS.find((candidate) => candidate.key === tab)!;
  const exceptions = useExceptions(current.reviewed, current.group, paging.query);
  const review = useBillMutation(billRequests.review);
  const rows = exceptions.data?.items;
  const counts = exceptions.data?.counts;
  const summary = exceptions.data?.summary;
  const isSelected = (row: ExceptionRow) => selected.some((other) => keyOf(other) === keyOf(row));

  async function markSelected() {
    setBulkBusy(true);

    try {
      for (const row of selected) {
        await review.mutateAsync({ subjectType: row.subject_type, subjectId: row.subject_id, note: null });
      }

      toast(`${selected.length} marked reviewed and logged`);
      setSelected([]);
    } finally {
      setBulkBusy(false);
    }
  }

  return (
    <div className="flex flex-col gap-[22px]">
      <StatGrid label="Figures">
        <StatCard label="To review" value={counts?.to_review ?? "-"} note={counts ? `${counts.high} high priority` : " "} featured />
        <StatCard label="Money involved" value={summary ? formatKobo(summary.money_kobo) : "-"} note="Refunds, shortages, reversals" />
        <StatCard label="Oldest" value={summary?.oldest ? timeOpen(summary.oldest.at, now) : "None"} note={summary?.oldest?.label ?? "Nothing waiting"} />
        <StatCard label="Reviewed this week" value={summary?.reviewed_this_week ?? "-"} note={summary && summary.reviewers.length > 0 ? `By ${summary.reviewers.map((name) => name.split(/\s+/)[0]).join(" and ")}` : "Nobody yet"} />
      </StatGrid>

      <section aria-label="Review queue" className="overflow-hidden rounded-[18px] border bg-card">
        <div className="px-5">
          <UnderlineTabs label="Kind">
            {TABS.map((candidate) => (
              <UnderlineTab
                key={candidate.key}
                active={tab === candidate.key}
                count={counts?.[candidate.count]}
                onClick={() => {
                  setTab(candidate.key);
                  setSelected([]);
                  paging.reset();
                }}
              >
                {candidate.label}
              </UnderlineTab>
            ))}
          </UnderlineTabs>
        </div>

        {selected.length > 0 ? (
          <div className="mx-5 mt-3.5 flex items-center gap-2.5 rounded-xl bg-sidebar px-3.5 py-2.5 text-white">
            <strong>{selected.length} selected</strong>
            <span className="flex-1" />
            <button type="button" onClick={markSelected} disabled={bulkBusy} className="h-[34px] rounded-[9px] bg-gold px-3 text-[13px] font-bold text-[#1e0e26] disabled:opacity-70">
              {bulkBusy ? "Marking..." : "Mark reviewed"}
            </button>
            <button type="button" onClick={() => setSelected([])} className="h-[34px] rounded-[9px] px-3 text-[13px] font-bold text-[#f5e3b3]">
              Clear
            </button>
          </div>
        ) : null}

        {exceptions.isError ? (
          <Alert variant="destructive" className="m-5">
            {exceptions.error.message}
          </Alert>
        ) : null}

        <div className="overflow-x-auto">
          <table className={cn("w-full min-w-[980px] border-collapse text-sm", exceptions.isPlaceholderData && "opacity-60")} aria-label="Exceptions" aria-busy={exceptions.isFetching}>
            <thead>
              <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
                <th scope="col" className="w-12 py-3 pl-5">
                  <span className="sr-only">Select</span>
                </th>
                <th scope="col" className="w-[190px] p-3">
                  What
                </th>
                <th scope="col" className="p-3">
                  Detail
                </th>
                <th scope="col" className="w-[160px] p-3">
                  Record
                </th>
                <th scope="col" className="w-[150px] p-3">
                  By
                </th>
                <th scope="col" className="w-[130px] p-3">
                  When
                </th>
                <th scope="col" className="w-[110px] py-3 pr-5 pl-3">
                  <span className="sr-only">Action</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {exceptions.isPending
                ? Array.from({ length: 6 }, (_, index) => (
                    <tr key={index} className="border-t border-[#f3eff6]">
                      <td colSpan={7} className="px-5 py-3.5">
                        <Skeleton className="h-5" />
                      </td>
                    </tr>
                  ))
                : rows?.map((row) => {
                    const done = row.review !== null;
                    const checked = isSelected(row);

                    return (
                      <tr key={keyOf(row)} className={cn("border-t border-[#f3eff6] align-middle hover:bg-[#fbf8fd]", checked && "bg-[#faf6fd]", done && "opacity-75")}>
                        <td className="py-3.5 pl-5">
                          {done ? null : (
                            <input
                              type="checkbox"
                              aria-label={`Select ${recordLabel(row)}`}
                              checked={checked}
                              onChange={() => setSelected(checked ? selected.filter((other) => keyOf(other) !== keyOf(row)) : [...selected, row])}
                              className="size-[18px] accent-primary"
                            />
                          )}
                        </td>
                        <td className="px-3 py-3.5">
                          <span className="flex flex-col items-start gap-1">
                            <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-bold whitespace-nowrap", TONE[row.code] ?? TONE.R8)}>{row.label}</span>
                            {row.high_priority && !done ? <span className="text-[11px] font-bold text-[#a1202a]">High priority</span> : null}
                          </span>
                        </td>
                        <td className="px-3 py-3.5 text-[#3d3342]">{detailOf(row)}</td>
                        <td className="px-3 py-3.5">
                          <RecordLink row={row} />
                          {row.order ? <span className="block text-xs text-muted-foreground">{row.order.customer_name}</span> : null}
                        </td>
                        <td className="px-3 py-3.5">{row.by ?? "System"}</td>
                        <td className="px-3 py-3.5 text-[13px] text-muted-foreground">{formatDateTime(row.at)}</td>
                        <td className="py-3.5 pr-5 pl-3">
                          <button type="button" onClick={() => setOpen(row)} className="h-9 rounded-[10px] border border-[#e4dcea] bg-card px-3.5 text-[13px] font-semibold text-[#3f1c60] hover:bg-muted">
                            {done ? "View" : "Review"}
                          </button>
                        </td>
                      </tr>
                    );
                  })}
            </tbody>
          </table>
        </div>

        {rows?.length === 0 ? <p className="px-6 py-12 text-center text-muted-foreground">Nothing here. Everything in this view has been reviewed.</p> : null}

        <div className="border-t px-5 py-3.5">
          <Pager pagination={exceptions.data?.pagination} onPage={paging.onPage} onPageSize={paging.onPageSize} noun="item" />
        </div>
      </section>

      <ReviewDrawer row={open} onClose={() => setOpen(null)} onReviewed={(row) => setSelected(selected.filter((other) => keyOf(other) !== keyOf(row)))} />
    </div>
  );
}

function ReviewDrawer({ row, onClose, onReviewed }: { row: ExceptionRow | null; onClose: () => void; onReviewed: (row: ExceptionRow) => void }) {
  const toast = useToast();
  const review = useBillMutation(billRequests.review);
  const [note, setNote] = useState("");
  const [failure, setFailure] = useState<string | null>(null);
  const before = beforeAfter(row);

  function close() {
    setNote("");
    setFailure(null);
    onClose();
  }

  async function mark() {
    if (!row) {
      return;
    }

    try {
      await review.mutateAsync({ subjectType: row.subject_type, subjectId: row.subject_id, note: note.trim() || null });
      toast("Marked reviewed and logged");
      onReviewed(row);
      close();
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <Dialog open={row !== null} onOpenChange={(next) => (next ? null : close())}>
      <DialogContent
        className="top-0 right-0 left-auto flex h-dvh max-h-dvh w-full max-w-[440px] translate-x-0 translate-y-0 flex-col gap-0 rounded-none rounded-l-[20px] p-0 data-[ending-style]:translate-x-full data-[ending-style]:scale-100 data-[starting-style]:translate-x-full data-[starting-style]:scale-100"
        closeClassName="top-5 right-4"
      >
        {row ? (
          <>
            <div className="flex flex-col gap-2 border-b p-[22px] pr-14">
              <span className={cn("self-start rounded-full px-2.5 py-0.5 text-xs font-bold", TONE[row.code] ?? TONE.R8)}>{row.label}</span>
              <DialogTitle className="pr-0 text-xl">{detailOf(row)}</DialogTitle>
              <DialogDescription className="sr-only">Check what happened, then mark it reviewed.</DialogDescription>
            </div>
            <div className="flex flex-1 flex-col gap-4 overflow-y-auto p-[22px]">
              <dl className="grid grid-cols-[110px_minmax(0,1fr)] gap-2.5 rounded-[14px] bg-[#faf8fc] p-3.5 text-[13px]">
                <dt className="text-muted-foreground">Record</dt>
                <dd className="font-semibold">
                  <RecordLink row={row} />
                </dd>
                <dt className="text-muted-foreground">Done by</dt>
                <dd>{row.by ?? "System"}</dd>
                <dt className="text-muted-foreground">When</dt>
                <dd>{formatDateTime(row.at)}</dd>
                {row.item_name ? (
                  <>
                    <dt className="text-muted-foreground">Item</dt>
                    <dd>{row.item_name}</dd>
                  </>
                ) : null}
              </dl>

              {before ? (
                <div className="grid grid-cols-2 gap-2.5 rounded-[14px] border p-3.5 text-[13px]">
                  <div>
                    <p className="text-xs text-muted-foreground">Before</p>
                    <p className="font-bold text-[#7a6e80] tabular-nums">{before[0]}</p>
                  </div>
                  <div>
                    <p className="text-xs text-muted-foreground">After</p>
                    <p className="font-bold text-primary tabular-nums">{before[1]}</p>
                  </div>
                </div>
              ) : null}

              {row.review ? (
                <p className="flex items-start gap-2 rounded-[14px] bg-success-soft p-3.5 text-[13px] text-success">
                  <Check className="mt-0.5 size-4 shrink-0" aria-hidden />
                  Reviewed by {row.review.by}, {formatDateTime(row.review.at)}
                  {row.review.note ? `: ${row.review.note}` : ""}
                </p>
              ) : (
                <div className="flex flex-col gap-1.5">
                  <label htmlFor="review-note" className="text-[13px] font-semibold">
                    Your note <span className="font-normal text-muted-foreground">(optional, kept in the audit log)</span>
                  </label>
                  <Textarea id="review-note" rows={3} maxLength={500} placeholder="What you checked" value={note} onChange={(event) => setNote(event.target.value)} />
                </div>
              )}
              {failure ? <Alert variant="destructive">{failure}</Alert> : null}
            </div>
            <div className="flex gap-2.5 border-t px-[22px] pt-4 pb-[22px]">
              {row.review ? (
                <DialogClose className="h-[46px] flex-1 rounded-xl bg-primary font-semibold text-primary-foreground">Close</DialogClose>
              ) : (
                <>
                  <DialogClose className="flex h-[46px] flex-1 items-center justify-center gap-1.5 rounded-xl border border-[#e4dcea] bg-card font-semibold text-[#3f1c60]">
                    <X className="size-4" aria-hidden />
                    Not now
                  </DialogClose>
                  <Button type="button" className="h-[46px] flex-[2]" onClick={mark} disabled={review.isPending}>
                    {review.isPending ? "Saving..." : "Mark reviewed"}
                  </Button>
                </>
              )}
            </div>
          </>
        ) : null}
      </DialogContent>
    </Dialog>
  );
}

function RecordLink({ row }: { row: ExceptionRow }) {
  const links = useAreaLinks();
  const href = row.order ? links.visit(row.order.id) : row.code === "TRF" ? "/admin/transfers/" : row.closing_id ? "/admin/closings/" : null;

  return href ? (
    <Link href={href} className="font-semibold text-primary hover:underline">
      {recordLabel(row)}
    </Link>
  ) : (
    <span className="font-semibold">{recordLabel(row)}</span>
  );
}

function recordLabel(row: ExceptionRow): string {
  if (row.invoice_number) {
    return row.invoice_number;
  }

  if (row.order) {
    return row.order.reference;
  }

  return row.closing_id ? "End of day" : row.label;
}

/** A detail ends with a full stop, so what follows it reads as a new sentence. */
function detailOf(row: ExceptionRow): string {
  const parts = [row.item_name && !BILL_CODES.includes(row.code) ? null : row.item_name, row.detail].filter(Boolean).join(": ");
  const amount = row.new_price_kobo !== undefined && row.original_price_kobo !== undefined ? ` ${formatKobo(row.original_price_kobo)} to ${formatKobo(row.new_price_kobo)}` : "";
  const text = `${parts}${amount}`.trim();

  return text === "" || /[.!?]$/.test(text) ? text : `${text}.`;
}

function beforeAfter(row: ExceptionRow | null): [string, string] | null {
  if (row?.original_price_kobo !== undefined && row.new_price_kobo !== undefined) {
    return [formatKobo(row.original_price_kobo), formatKobo(row.new_price_kobo)];
  }

  return null;
}

function keyOf(row: ExceptionRow): string {
  return `${row.subject_type}-${row.subject_id}`;
}
