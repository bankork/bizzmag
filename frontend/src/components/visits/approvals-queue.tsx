"use client";

import Link from "next/link";
import { useState } from "react";
import { Check, Percent, Plus, X } from "lucide-react";
import { cn } from "cn";
import { StatCard, StatGrid, UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { useToast } from "@/components/shared/toast";
import { useNow } from "@/components/visits/visit-board";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from "@/components/ui/dialog";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { billRequests, useBillMutation } from "@/lib/api/billing";
import { ApiError } from "@/lib/api/errors";
import type { Approval } from "@/lib/api/types";
import { useApprovals, useDecidedApprovals, useVisitMutation, visitRequests } from "@/lib/api/visits";
import { useAreaLinks } from "@/lib/area-links";
import { formatBasisPoints } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { timeOpen } from "@/lib/visits";

type Kind = "all" | "discount" | "additional_service";

const KINDS: { key: Kind; label: string }[] = [
  { key: "all", label: "All" },
  { key: "discount", label: "Discounts" },
  { key: "additional_service", label: "Extra services" },
];

/** A request older than this shows its wait in red. */
const LONG_WAIT_MINUTES = 30;

/**
 * Admin › Approvals (FR-ADD-009, the bizzmag design): extra services staff
 * asked for and discounts above someone's limit, oldest first, with what
 * the bill becomes if approved, and today's answers beside them. Each
 * person sees only what they may decide. Nobody approves their own
 * request; the owner may, and it is flagged in the change log (BR-040).
 */
export function ApprovalsQueue() {
  const approvals = useApprovals();
  const decided = useDecidedApprovals();
  const now = useNow();
  const [kind, setKind] = useState<Kind>("all");
  const [rejecting, setRejecting] = useState<Approval | null>(null);
  const all = approvals.data ?? [];
  const shown = all.filter((request) => kind === "all" || request.type === kind);
  const oldest = all[0];
  const deciders = [...new Set((decided.data?.items ?? []).map((item) => item.decided_by?.split(/\s+/)[0]).filter(Boolean))];

  return (
    <div className="flex flex-col gap-[22px]">
      <StatGrid label="Figures">
        <StatCard label="Waiting" value={approvals.data ? all.length : "-"} note="Across all open visits" featured />
        <StatCard label="Oldest" value={oldest?.requested_at ? timeOpen(oldest.requested_at, now) : "None"} note={oldest ? titleOf(oldest) : "Nothing waiting"} />
        <StatCard label="Decided today" value={decided.data ? (decided.data.pagination?.total ?? decided.data.items.length) : "-"} note={deciders.length > 0 ? `By ${listOf(deciders)}` : "No answers yet today"} />
        <StatCard label="Average wait" value={decided.data?.averageWait != null ? minutes(decided.data.averageWait) : "None"} note="From ask to answer, this week" />
      </StatGrid>

      <UnderlineTabs label="Kind">
        {KINDS.map((tab) => (
          <UnderlineTab key={tab.key} active={kind === tab.key} count={all.filter((request) => tab.key === "all" || request.type === tab.key).length} onClick={() => setKind(tab.key)}>
            {tab.label}
          </UnderlineTab>
        ))}
      </UnderlineTabs>

      <div className="flex flex-wrap items-start gap-5">
        <div className="flex min-w-0 flex-[999_1_560px] flex-col gap-3.5">
          {approvals.isPending ? (
            <>
              <Skeleton className="h-52 rounded-[18px]" />
              <Skeleton className="h-52 rounded-[18px]" />
            </>
          ) : null}
          {approvals.isError ? <Alert variant="destructive">{approvals.error.message}</Alert> : null}

          {approvals.data && shown.length === 0 ? (
            <div className="flex flex-col items-center gap-2 rounded-[18px] border border-dashed border-[#d9cde2] bg-card px-6 py-14 text-center">
              <span className="flex size-[52px] items-center justify-center rounded-full bg-success-soft text-success">
                <Check className="size-6" strokeWidth={2.6} aria-hidden />
              </span>
              <p className="font-heading text-[17px] font-bold">Nothing waiting here</p>
              <p className="text-muted-foreground">New requests appear the moment someone asks.</p>
            </div>
          ) : null}

          {shown.length > 0 ? (
            <ul className="flex flex-col gap-3.5" aria-label="Waiting for approval">
              {shown.map((request) => (
                <li key={request.type === "discount" ? `d-${request.approval_request_id}` : `e-${request.order_item_id}`}>
                  <RequestCard request={request} now={now} onReject={() => setRejecting(request)} />
                </li>
              ))}
            </ul>
          ) : null}
        </div>

        <aside aria-labelledby="decided-title" className="flex min-w-0 flex-[1_1_300px] flex-col gap-3 rounded-[18px] border bg-card p-5">
          <h2 id="decided-title" className="font-heading text-[17px] font-bold">
            Decided today
          </h2>
          {decided.isPending ? <Skeleton className="h-24" /> : null}
          {decided.data?.items.length === 0 ? <p className="text-sm text-muted-foreground">No answers yet today.</p> : null}
          {decided.data?.items.map((item, index) => (
            <div key={`${item.order.id}-${item.decided_at}-${index}`} className="flex items-start gap-2.5 border-b border-[#f3eff6] pb-3 last:border-0 last:pb-0">
              <span className={cn("flex size-6 shrink-0 items-center justify-center rounded-full", item.approved ? "bg-success-soft text-success" : "bg-danger-soft text-[#a1202a]")}>
                {item.approved ? <Check className="size-3.5" strokeWidth={3} aria-hidden /> : <X className="size-3.5" strokeWidth={3} aria-hidden />}
              </span>
              <div className="min-w-0 flex-1">
                <p className="text-[13px] font-semibold">
                  {item.approved ? "Approved" : "Rejected"}: {item.type === "discount" ? `discount for ${item.customer_name}` : `${item.title} for ${item.customer_name}`}
                </p>
                <p className="mt-0.5 text-xs text-muted-foreground">
                  {item.decided_by ?? "Someone"} · {clock(item.decided_at)}
                  {item.reason ? ` · "${item.reason}"` : ""}
                </p>
              </div>
            </div>
          ))}
        </aside>
      </div>

      <RejectDialog request={rejecting} onClose={() => setRejecting(null)} />
    </div>
  );
}

function RequestCard({ request, now, onReject }: { request: Approval; now: Date; onReject: () => void }) {
  const links = useAreaLinks();
  const toast = useToast();
  const approveExtra = useVisitMutation(visitRequests.approve);
  const approveDiscount = useBillMutation(billRequests.approveDiscount);
  const [failure, setFailure] = useState<string | null>(null);
  const busy = approveExtra.isPending || approveDiscount.isPending;
  const discount = request.type === "discount";
  const waited = request.requested_at ? Math.floor((now.getTime() - new Date(request.requested_at).getTime()) / 60_000) : 0;
  const who = request.requested_by.name ?? "Staff";

  async function approve() {
    setFailure(null);

    try {
      if (request.type === "discount") {
        await approveDiscount.mutateAsync({ requestId: request.approval_request_id });
      } else {
        await approveExtra.mutateAsync({ itemId: request.order_item_id });
      }

      toast(`Approved. ${who.split(/\s+/)[0]} is told`);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <article className="flex flex-col gap-3.5 rounded-[18px] border bg-card px-5 py-[18px]">
      <div className="flex items-start gap-3.5">
        <span className={cn("flex size-11 shrink-0 items-center justify-center rounded-[14px]", discount ? "bg-[#faf1da] text-[#7a5a12]" : "bg-[#f3eef7] text-primary")}>
          {discount ? <Percent className="size-5" aria-hidden /> : <Plus className="size-5" aria-hidden />}
        </span>
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-bold", discount ? "bg-[#faf1da] text-[#7a5a12]" : "bg-[#f3eef7] text-primary")}>{discount ? "Discount" : "Extra service"}</span>
            {request.requested_at ? (
              <span className={cn("text-xs font-semibold", waited >= LONG_WAIT_MINUTES ? "text-[#a1202a]" : "text-muted-foreground")}>Waiting {timeOpen(request.requested_at, now)}</span>
            ) : null}
          </div>
          <h2 className="mt-1.5 font-heading text-[17px] font-bold">{titleOf(request)}</h2>
          {request.note ? <p className="mt-1 text-[13px] text-[#3d3342]">&ldquo;{request.note}&rdquo;</p> : null}
        </div>
      </div>

      <dl className="grid grid-cols-2 gap-2.5 rounded-xl bg-[#faf8fc] px-3.5 py-3 text-[13px] sm:grid-cols-4">
        <div>
          <dt className="text-xs text-muted-foreground">Asked by</dt>
          <dd className="font-semibold">{who}</dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">Visit</dt>
          <dd>
            <Link href={links.visit(request.order.id)} className="font-semibold text-primary hover:underline">
              {request.order.reference}
            </Link>
          </dd>
        </div>
        {request.type === "discount" ? (
          <>
            <div>
              <dt className="text-xs text-muted-foreground">Bill now</dt>
              <dd className="font-semibold tabular-nums">{formatKobo(request.total_now_kobo)}</dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">If approved</dt>
              <dd className="font-bold text-primary tabular-nums">{formatKobo(request.total_after_kobo)}</dd>
            </div>
          </>
        ) : (
          <>
            <div>
              <dt className="text-xs text-muted-foreground">Customer</dt>
              <dd className="font-semibold">{request.order.customer_name}</dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">If approved</dt>
              <dd className="font-bold text-primary tabular-nums">{request.line_value_kobo !== undefined ? `+${formatKobo(request.line_value_kobo)}` : "Added to the bill"}</dd>
            </div>
          </>
        )}
      </dl>

      {failure ? <Alert variant="destructive">{failure}</Alert> : null}

      <div className="flex flex-wrap items-center justify-between gap-2.5">
        <span className="text-xs text-muted-foreground">
          {discount ? "Above the limit of the person who gave it, so a second person decides." : "Extras staff ask for are added only after approval."}
        </span>
        <div className="flex gap-2">
          <Button type="button" variant="outline" className="h-[42px] text-[#a1202a]" onClick={onReject} disabled={busy}>
            Reject
          </Button>
          <Button type="button" className="h-[42px] px-[18px]" onClick={approve} disabled={busy}>
            {busy ? "Approving..." : "Approve"}
          </Button>
        </div>
      </div>
    </article>
  );
}

function RejectDialog({ request, onClose }: { request: Approval | null; onClose: () => void }) {
  const toast = useToast();
  const rejectExtra = useVisitMutation(visitRequests.reject);
  const rejectDiscount = useBillMutation(billRequests.rejectDiscount);
  const [reason, setReason] = useState("");
  const [tried, setTried] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const busy = rejectExtra.isPending || rejectDiscount.isPending;
  const who = request?.requested_by.name?.split(/\s+/)[0] ?? "the person who asked";

  function close() {
    setReason("");
    setTried(false);
    setFailure(null);
    onClose();
  }

  async function reject() {
    if (!request) {
      return;
    }

    if (reason.trim().length < 3) {
      setTried(true);

      return;
    }

    try {
      if (request.type === "discount") {
        await rejectDiscount.mutateAsync({ requestId: request.approval_request_id, reason: reason.trim() });
      } else {
        await rejectExtra.mutateAsync({ itemId: request.order_item_id, reason: reason.trim() });
      }

      toast(`Rejected. ${who} sees your reason`);
      close();
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <Dialog open={request !== null} onOpenChange={(open) => (open ? null : close())}>
      <DialogContent className="max-w-[440px]">
        <DialogTitle>Reject this request?</DialogTitle>
        <DialogDescription className="text-[#3d3342]">
          {request ? titleOf(request) : ""}. Say why, so {who} knows what to tell the customer.
        </DialogDescription>
        <div className="mt-4 flex flex-col gap-1.5">
          <label htmlFor="reject-reason" className="text-[13px] font-semibold">
            Reason
          </label>
          <Textarea id="reject-reason" rows={3} maxLength={500} value={reason} onChange={(event) => setReason(event.target.value)} aria-invalid={tried && reason.trim().length < 3} />
          {tried && reason.trim().length < 3 ? <p className="text-xs text-[#a1202a]">Give a short reason.</p> : null}
        </div>
        {failure ? (
          <Alert variant="destructive" className="mt-3">
            {failure}
          </Alert>
        ) : null}
        <DialogFooter>
          <Button type="button" variant="outline" onClick={close}>
            Cancel
          </Button>
          <Button type="button" variant="destructive" onClick={reject} disabled={busy}>
            {busy ? "Rejecting..." : "Reject"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function titleOf(request: Approval): string {
  if (request.type === "discount") {
    const size = request.kind === "percent" ? formatBasisPoints(request.value) : formatKobo(request.value);

    return `${size} off ${possessive(request.order.customer_name)} bill`;
  }

  return `Add ${request.name}${request.quantity > 1 ? ` x ${request.quantity}` : ""}${request.line_value_kobo !== undefined ? `, ${formatKobo(request.line_value_kobo)}` : ""}`;
}

function possessive(name: string): string {
  return name.endsWith("s") ? `${name}'` : `${name}'s`;
}

function listOf(names: (string | undefined)[]): string {
  const clean = names.filter((name): name is string => Boolean(name));

  return clean.length <= 1 ? (clean[0] ?? "") : `${clean.slice(0, -1).join(", ")} and ${clean.at(-1)}`;
}

function minutes(total: number): string {
  return total < 60 ? `${total} min` : `${Math.floor(total / 60)} h ${total % 60} min`;
}

function clock(iso: string): string {
  return new Intl.DateTimeFormat("en-NG", { hour: "2-digit", minute: "2-digit", hour12: false, timeZone: "Africa/Lagos" }).format(new Date(iso));
}
