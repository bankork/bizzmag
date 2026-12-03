"use client";

import Link from "next/link";
import { useState } from "react";
import { Check, MoonStar, Tag, TriangleAlert, CircleMinus, Undo2, RotateCcw, ArrowLeftRight, type LucideIcon } from "lucide-react";
import { Pager, usePaging } from "@/components/shared/data-table";
import { EmptyState, IconChip, UnderlineTab, UnderlineTabs, type Tone } from "@/components/shared/kit";
import { Skeleton } from "@/components/ui/skeleton";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { billRequests, useBillMutation, useExceptions, type ExceptionFilter } from "@/lib/api/billing";
import { formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { useAreaLinks } from "@/lib/area-links";

/** A detail ends with a full stop, so what follows it reads as a new sentence. */
function sentence(text: string | null | undefined): string {
  const trimmed = (text ?? "").trim();

  return trimmed === "" || /[.!?]$/.test(trimmed) ? trimmed : `${trimmed}.`;
}

/**
 * Admin › Review queue (DR-011, FR-DASH-011 to 016): late work or extra
 * requests on services not on the bill (R7, high priority), changed prices
 * (R8), bills finalised with an exception (R9), and from Phase 6 approved
 * over-limit discounts, removed items, reversals, refunds, end-of-day
 * differences and transfers not received. Marking one reviewed is a flag
 * only; it stays in the reports.
 */
export function ExceptionsList() {
  const links = useAreaLinks();
  const [reviewed, setReviewed] = useState<ExceptionFilter>("no");
  const paging = usePaging();
  const exceptions = useExceptions(reviewed, paging.query);
  const review = useBillMutation(billRequests.review);
  const rows = exceptions.data?.items;

  return (
    <div className="flex flex-col gap-5">
      <UnderlineTabs label="Show">
        {SHOW.map((tab) => (
          <UnderlineTab
            key={tab.key}
            active={reviewed === tab.key}
            count={reviewed === tab.key ? exceptions.data?.pagination?.total : undefined}
            onClick={() => {
              setReviewed(tab.key);
              paging.reset();
            }}
          >
            {tab.label}
          </UnderlineTab>
        ))}
      </UnderlineTabs>

      {exceptions.isError ? <Alert variant="destructive">{exceptions.error.message}</Alert> : null}
      {exceptions.isPending ? <Skeleton className="h-64 w-full rounded-[18px]" /> : null}

      {rows?.length === 0 ? (
        <EmptyState icon={Check} title="Nothing here">
          {reviewed === "no" ? "Everything has been reviewed." : "No items in this view."}
        </EmptyState>
      ) : null}

      {rows && rows.length > 0 ? (
        <div className="overflow-hidden rounded-[18px] border bg-card">
          <ul className={exceptions.isPlaceholderData ? "opacity-60" : undefined} aria-label="Exceptions">
            {rows.map((row) => {
              const kind = KIND[row.code] ?? { icon: TriangleAlert, tone: "plum" as Tone };

              return (
                <li key={`${row.subject_type}-${row.subject_id}`} className="flex flex-col gap-3 border-b border-[#f5f1f7] px-5 py-4 last:border-0 hover:bg-[#fbf8fd] sm:flex-row sm:items-center">
                  <IconChip icon={kind.icon} tone={row.high_priority ? "red" : kind.tone} className="hidden sm:flex" />
                  <div className="min-w-0 flex-1 space-y-0.5">
                    <p className="flex flex-wrap items-center gap-2 font-semibold">
                      {row.label}
                      {row.high_priority ? <Badge variant="danger">High priority</Badge> : null}
                      {row.review ? <Badge variant="success">Reviewed</Badge> : null}
                    </p>
                    <p className="text-[13px] text-muted-foreground">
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
                    <p className="text-xs text-[#7a6e80]">
                      {row.order ? (
                        <Link href={links.visit(row.order.id)} className="font-semibold text-primary hover:underline">
                          {row.order.customer_name}, {row.order.reference}
                        </Link>
                      ) : row.closing_id ? (
                        <Link href="/admin/closings/" className="font-semibold text-primary hover:underline">
                          End of day
                        </Link>
                      ) : null}
                      {row.by ? ` · ${row.by}` : ""} · {formatDateTime(row.at)}
                    </p>
                    {row.review ? (
                      <p className="text-xs text-success">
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
              );
            })}
          </ul>
          <div className="border-t px-5 py-3">
            <Pager pagination={exceptions.data?.pagination} onPage={paging.onPage} onPageSize={paging.onPageSize} noun="item" />
          </div>
        </div>
      ) : null}
    </div>
  );
}

const SHOW: { key: ExceptionFilter; label: string }[] = [
  { key: "no", label: "Not reviewed yet" },
  { key: "yes", label: "Reviewed" },
  { key: "all", label: "All" },
];

const KIND: Record<string, { icon: LucideIcon; tone: Tone }> = {
  DSC: { icon: Tag, tone: "plum" },
  CAN: { icon: CircleMinus, tone: "plum" },
  REV: { icon: Undo2, tone: "plum" },
  REF: { icon: RotateCcw, tone: "plum" },
  CLS: { icon: MoonStar, tone: "amber" },
  TRF: { icon: ArrowLeftRight, tone: "amber" },
};
