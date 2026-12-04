"use client";

import Link from "next/link";
import { useState } from "react";
import { Check, LoaderCircle } from "lucide-react";
import { cn } from "cn";
import { useRecordWork, peopleOn, type RecordOutcome } from "@/components/staff/record-work";
import { PhoneHeader } from "@/components/shared/phone-header";
import { useNow } from "@/components/visits/visit-board";
import { Alert } from "@/components/ui/alert";
import { Dialog, DialogClose, DialogDescription, DialogTitle, SheetContent } from "@/components/ui/dialog";
import { Skeleton } from "@/components/ui/skeleton";
import type { Order, OrderItem } from "@/lib/api/types";
import { useMyWork, useOrders } from "@/lib/api/visits";
import { acceptsWork, forStaff, timeOpen, waitingForMe } from "@/lib/visits";

type VisitState = "for_you" | "waiting" | "done_by_others" | "recorded_by_you" | "nothing";

const TAGS: Record<VisitState, { label: string; className: string }> = {
  for_you: { label: "For you", className: "bg-[#faf1da] text-[#7a5a12]" },
  waiting: { label: "Waiting", className: "bg-[#f6f3f8] text-[#5a4e60]" },
  done_by_others: { label: "Done by others", className: "bg-[#f3eef7] text-primary" },
  recorded_by_you: { label: "Recorded by you", className: "bg-success-soft text-success" },
  nothing: { label: "No services", className: "bg-[#f6f3f8] text-[#5a4e60]" },
};

/**
 * Staff › Today (UI-010, the bizzmag design): how many services wait for
 * me and how many I recorded today, then the open visits, mine first. Tap
 * a visit and record from the sheet in one more tap; "Full visit" has
 * everything else. No prices, no phone numbers: the API does not send them.
 */
export function StaffToday() {
  const orders = useOrders({ status: "open" });
  const billed = useOrders({ status: "recently_billed" });
  const today = useMyWork({ period: "today" });
  const now = useNow();
  const [show, setShow] = useState<"mine" | "all" | null>(null);
  const [openId, setOpenId] = useState<number | null>(null);

  const visits = forStaff(orders.data?.orders ?? []);
  const mine = visits.filter(isMine);
  const shown = (show ?? (mine.length > 0 ? "mine" : "all")) === "mine" ? mine : visits;
  const current = visits.find((visit) => visit.id === openId) ?? null;

  return (
    <div className="flex flex-col gap-3.5">
      <PhoneHeader>
        <div className="flex gap-2.5">
          <div className="flex-1 rounded-2xl bg-gold/15 p-3">
            <p className="font-heading text-[22px] font-extrabold text-[#f5e3b3] tabular-nums">{orders.data ? waitingForMe(orders.data.orders) : "-"}</p>
            <p className="text-xs text-[#e8d9a8]">Waiting for you</p>
          </div>
          <div className="flex-1 rounded-2xl bg-white/[0.07] p-3">
            <p className="font-heading text-[22px] font-extrabold tabular-nums">{today.data ? today.data.summary.total : "-"}</p>
            <p className="text-xs text-[#cdbfd6]">Recorded today</p>
          </div>
        </div>
      </PhoneHeader>

      <div role="group" aria-label="Show" className="flex rounded-[14px] bg-[#efe8f4] p-1">
        {(
          [
            ["mine", "For you"],
            ["all", "All open"],
          ] as const
        ).map(([key, label]) => {
          const on = (show ?? (mine.length > 0 ? "mine" : "all")) === key;

          return (
            <button
              key={key}
              type="button"
              aria-pressed={on}
              onClick={() => setShow(key)}
              className={cn("h-10 flex-1 rounded-[11px] text-sm", on ? "bg-card font-bold text-[#3f1c60] shadow-[0_1px_2px_rgba(30,14,38,0.14)]" : "font-medium text-muted-foreground")}
            >
              {label}
            </button>
          );
        })}
      </div>

      {orders.isPending ? (
        <div className="flex flex-col gap-3">
          {Array.from({ length: 3 }, (_, index) => (
            <Skeleton key={index} className="h-[118px] rounded-[20px]" />
          ))}
        </div>
      ) : null}
      {orders.isError ? <Alert variant="destructive">{orders.error.message}</Alert> : null}

      {orders.data && shown.length === 0 ? (
        <p className="rounded-[20px] border bg-card p-6 text-center text-sm text-muted-foreground">
          {visits.length === 0 ? "No open visits right now. They appear here as soon as the desk opens one." : "Nothing assigned to you. Choose All open to see every visit."}
        </p>
      ) : null}

      {shown.length > 0 ? (
        <ul className="flex flex-col gap-3" aria-label="Open visits">
          {shown.map((visit) => {
            const state = stateOf(visit);
            const services = visit.items.filter((item) => item.type === "service" && acceptsWork(item));

            return (
              <li key={visit.id}>
                <button
                  type="button"
                  onClick={() => setOpenId(visit.id)}
                  className={cn(
                    "flex w-full flex-col gap-1.5 rounded-[20px] bg-card p-4 text-left transition-transform active:scale-[0.98]",
                    state === "for_you" ? "border-2 border-gold shadow-[0_12px_24px_-16px_rgba(122,90,18,0.5)]" : "border",
                  )}
                >
                  <span className="flex items-center justify-between gap-2">
                    <span className={cn("rounded-full px-2.5 py-1 text-xs font-bold", TAGS[state].className)}>{TAGS[state].label}</span>
                    <span className="text-xs text-muted-foreground tabular-nums">{timeOpen(visit.opened_at, now)}</span>
                  </span>
                  <span className="block font-heading text-[17px] font-bold">{visit.customer_name}</span>
                  <span className="block text-sm text-[#3d3342]">{services.map((item) => item.name).join(", ") || "No services"}</span>
                  <span className="flex items-center justify-between text-xs text-muted-foreground">
                    <span className="tabular-nums">{visit.reference}</span>
                    <span>
                      {visit.progress.recorded} of {visit.progress.services} done
                    </span>
                  </span>
                </button>
              </li>
            );
          })}
        </ul>
      ) : null}

      <RecentlyBilled visits={billed.data?.orders ?? []} />

      <Dialog open={current !== null} onOpenChange={(open) => (open ? null : setOpenId(null))}>
        {current ? <RecordSheet key={current.id} visit={current} now={now} /> : null}
      </Dialog>
    </div>
  );
}

/** One tap from Today: the service waiting for me (or the one to join), and a big button. */
function RecordSheet({ visit, now }: { visit: Order; now: Date }) {
  const work = useRecordWork();
  const choices = visit.items.filter((item) => item.type === "service" && acceptsWork(item));
  const [pickedId, setPickedId] = useState<number | null>(firstFor(choices, work)?.id ?? choices[0]?.id ?? null);
  const [done, setDone] = useState<{ item: OrderItem; joined: boolean } | null>(null);
  const [problem, setProblem] = useState<RecordOutcome | null>(null);
  const picked = choices.find((item) => item.id === pickedId) ?? null;
  const canRecord = picked ? work.canRecord(picked, false) : false;
  const canJoin = picked ? work.canJoin(picked, false) : false;

  async function act() {
    if (!picked) {
      return;
    }

    setProblem(null);
    const outcome = canJoin ? await work.join(picked) : await work.record(picked);

    if (outcome.ok) {
      setDone({ item: picked, joined: canJoin });
    } else {
      setProblem(outcome);
    }
  }

  if (done) {
    return (
      <SheetContent>
        <div className="flex flex-col items-center gap-3 pt-3 pb-1 text-center">
          <span className="flex size-16 items-center justify-center rounded-full bg-success-soft text-success motion-safe:animate-pop">
            <Check className="size-8" strokeWidth={2.6} aria-hidden />
          </span>
          <DialogTitle className="pr-0 text-[22px]">Recorded</DialogTitle>
          <DialogDescription className="mt-0 max-w-[280px] text-[15px]">
            {done.joined ? `You joined ${done.item.name} for ${visit.customer_name}. The credit is split by the service rule.` : `${done.item.name} for ${visit.customer_name} is recorded under your name. The desk can see it now.`}
          </DialogDescription>
          <DialogClose className="mt-2 h-[54px] w-full rounded-2xl bg-sidebar text-base font-bold text-white">Done</DialogClose>
        </div>
      </SheetContent>
    );
  }

  return (
    <SheetContent>
      <div>
        <p className="text-xs text-muted-foreground tabular-nums">
          {visit.reference} · open {timeOpen(visit.opened_at, now)}
        </p>
        <DialogTitle className="mt-0.5 pr-0 text-[22px]">{visit.customer_name}</DialogTitle>
        <DialogDescription className="sr-only">Record the service you did on this visit.</DialogDescription>
      </div>

      {choices.length === 0 ? <p className="text-sm text-muted-foreground">There is nothing to record on this visit.</p> : null}

      <div role="radiogroup" aria-label="Service" className="flex flex-col gap-2">
        {choices.map((item) => {
          const on = item.id === pickedId;

          return (
            <button
              key={item.id}
              type="button"
              role="radio"
              aria-checked={on}
              onClick={() => {
                setPickedId(item.id);
                setProblem(null);
              }}
              className={cn("flex items-center gap-3 rounded-2xl p-4 text-left", on ? "border-2 border-primary bg-[#faf6fd]" : "border border-[#e0d7e7] bg-card")}
            >
              <span aria-hidden className={cn("size-[22px] shrink-0 rounded-full bg-card", on ? "border-[6px] border-primary" : "border-2 border-[#c9bed0]")} />
              <span className="min-w-0 flex-1">
                <span className="block font-bold">
                  {item.name}
                  {item.quantity > 1 ? ` x ${item.quantity}` : ""}
                </span>
                <span className="block text-xs text-muted-foreground">{peopleOn(item)}</span>
              </span>
            </button>
          );
        })}
      </div>

      {picked && canJoin ? (
        <p role="note" className="rounded-[14px] bg-warning-soft px-3.5 py-3 text-[13px] text-[#6e4000]">
          {picked.work?.submitted_by.name} already recorded this. If you helped, join and the credit is split by the service rule.
        </p>
      ) : null}
      {problem && !problem.ok ? <Alert variant={problem.tone === "info" ? "info" : "destructive"}>{problem.text}</Alert> : null}
      {work.myEmployeeId === null ? <p className="text-sm text-muted-foreground">You are not set up to be credited for salon work.</p> : null}

      {canRecord || canJoin ? (
        <button
          type="button"
          onClick={act}
          disabled={work.busy}
          className="flex h-[58px] items-center justify-center gap-2.5 rounded-[18px] bg-primary text-[17px] font-bold text-primary-foreground shadow-[0_14px_28px_-14px_rgba(91,42,134,0.8)] transition-transform active:scale-[0.98] disabled:opacity-80"
        >
          {work.busy ? <LoaderCircle className="size-5 animate-spin" aria-hidden /> : null}
          {canJoin ? "Join this service" : "I did this"}
        </button>
      ) : picked?.work?.includes_me ? (
        <p className="flex h-[58px] items-center justify-center rounded-[18px] bg-success-soft font-bold text-success">Already recorded</p>
      ) : null}

      <div className="grid grid-cols-2 gap-2">
        <DialogClose className="h-12 rounded-[14px] border border-[#e4dcea] bg-card font-semibold text-[#3f1c60]">Not now</DialogClose>
        <Link href={`/staff/visit/?id=${visit.id}`} className="flex h-12 items-center justify-center rounded-[14px] bg-[#f3eef7] font-semibold text-[#3f1c60]">
          Full visit
        </Link>
      </div>
    </SheetContent>
  );
}

/**
 * Visits billed within the late window (FR-EXE-013): forgotten work can
 * still be recorded on them. Collapsed by default so Today stays short.
 */
function RecentlyBilled({ visits }: { visits: Order[] }) {
  if (visits.length === 0) {
    return null;
  }

  return (
    <details className="rounded-[18px] border bg-card">
      <summary className="flex min-h-[52px] cursor-pointer items-center px-4 text-sm font-semibold">Recently billed ({visits.length}): forgot something?</summary>
      <ul className="border-t border-[#f0ebf3]" aria-label="Recently billed">
        {visits.map((visit) => (
          <li key={visit.id} className="border-b border-[#f5f1f7] last:border-0">
            <Link href={`/staff/visit/?id=${visit.id}`} className="block px-4 py-3.5 active:bg-muted">
              <span className="block font-semibold">{visit.customer_name}</span>
              <span className="block text-xs text-muted-foreground tabular-nums">
                {visit.reference} · {visit.progress.recorded} of {visit.progress.services} recorded
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </details>
  );
}

function isMine(visit: Order): boolean {
  return visit.items.some((item) => item.assigned_to_me || item.work?.includes_me);
}

function stateOf(visit: Order): VisitState {
  const services = visit.items.filter((item) => item.type === "service" && acceptsWork(item));

  if (services.some((item) => item.assigned_to_me && item.work === null)) {
    return "for_you";
  }

  if (services.some((item) => item.work === null)) {
    return "waiting";
  }

  if (services.some((item) => item.work && !item.work.includes_me)) {
    return services.some((item) => item.work?.includes_me) ? "recorded_by_you" : "done_by_others";
  }

  return services.length > 0 ? "recorded_by_you" : "nothing";
}

/** The service the sheet opens on: mine and waiting, then anything waiting, then one to join. */
function firstFor(items: OrderItem[], work: ReturnType<typeof useRecordWork>): OrderItem | undefined {
  return (
    items.find((item) => item.assigned_to_me && work.canRecord(item, false)) ??
    items.find((item) => work.canRecord(item, false)) ??
    items.find((item) => work.canJoin(item, false))
  );
}
