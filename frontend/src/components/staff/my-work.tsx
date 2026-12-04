"use client";

import { useState } from "react";
import { ChevronDown } from "lucide-react";
import { cn } from "cn";
import { Pager } from "@/components/shared/data-table";
import { PhoneHeader } from "@/components/shared/phone-header";
import { Alert } from "@/components/ui/alert";
import { Skeleton } from "@/components/ui/skeleton";
import type { ExecutionStatus, MyWork as MyWorkEntry } from "@/lib/api/types";
import { useMyWork, type MyWorkFilters } from "@/lib/api/visits";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatBasisPoints } from "@/lib/format";

type Period = NonNullable<MyWorkFilters["period"]>;
type Kind = "all" | NonNullable<MyWorkFilters["kind"]>;

const PERIODS: [Period, string][] = [
  ["today", "Today"],
  ["week", "This week"],
  ["month", "This month"],
];

const KINDS: [Kind, string][] = [
  ["all", "All"],
  ["solo", "On my own"],
  ["shared", "Shared"],
];

const STATUS: Record<ExecutionStatus, { label: string; className: string }> = {
  confirmed: { label: "Recorded", className: "text-primary" },
  disputed: { label: "Disputed", className: "text-[#a1202a]" },
  superseded: { label: "Replaced", className: "text-muted-foreground" },
  cancelled: { label: "Cancelled", className: "text-muted-foreground" },
};

/**
 * Staff › My work (the bizzmag design): the services I am credited on for
 * today, this week or this month, how many alone and how many with a team,
 * grouped by day. Tap one for the visit, who I worked with and its state.
 * Shares only, never money (BR-041).
 */
export function MyWork() {
  const [period, setPeriod] = useState<Period>("week");
  const [kind, setKind] = useState<Kind>("all");
  const [page, setPage] = useState(1);
  const [openId, setOpenId] = useState<number | null>(null);
  const work = useMyWork({ period, kind: kind === "all" ? undefined : kind, page });
  const summary = work.data?.summary;

  return (
    <div className="flex flex-col gap-3">
      <PhoneHeader>
        <div className="flex flex-col gap-4">
          <div role="group" aria-label="Period" className="flex rounded-[14px] bg-white/[0.08] p-1">
            {PERIODS.map(([key, label]) => (
              <button
                key={key}
                type="button"
                aria-pressed={period === key}
                onClick={() => {
                  setPeriod(key);
                  setPage(1);
                }}
                className={cn("h-[38px] flex-1 rounded-[11px] text-[13px]", period === key ? "bg-gold font-bold text-[#1e0e26]" : "font-medium text-[#cdbfd6]")}
              >
                {label}
              </button>
            ))}
          </div>
          <div className="grid grid-cols-3 gap-2">
            <HeaderFigure value={summary?.total} label="Services" gold />
            <HeaderFigure value={summary?.solo} label="On my own" />
            <HeaderFigure value={summary?.shared} label="With a team" />
          </div>
        </div>
      </PhoneHeader>

      <div role="group" aria-label="Show" className="flex gap-1.5">
        {KINDS.map(([key, label]) => (
          <button
            key={key}
            type="button"
            aria-pressed={kind === key}
            onClick={() => {
              setKind(key);
              setPage(1);
            }}
            className={cn("h-9 rounded-full px-3.5 text-[13px]", kind === key ? "border border-primary bg-primary font-semibold text-white" : "border border-[#e4dcea] bg-card font-medium text-[#3f1c60]")}
          >
            {label}
          </button>
        ))}
      </div>

      {work.isPending || (work.isPlaceholderData && work.isFetching) ? (
        <div className="flex flex-col gap-2.5" aria-busy>
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className="h-[72px] rounded-[18px]" />
          ))}
        </div>
      ) : null}
      {work.isError ? <Alert variant="destructive">{work.error.message}</Alert> : null}

      {work.data && !(work.isPlaceholderData && work.isFetching) ? (
        work.data.work.length === 0 ? (
          <p className="rounded-[18px] border bg-card p-6 text-center text-sm text-muted-foreground">Nothing recorded in this period. Services you record or are added to appear here.</p>
        ) : (
          <div className="flex flex-col gap-3" aria-label="My work" role="list">
            {byDay(work.data.work).map((day) => (
              <section key={day.key} role="listitem" className="flex flex-col gap-2">
                <h2 className="mx-0.5 mt-1 flex justify-between text-xs font-bold tracking-[0.08em] text-muted-foreground uppercase">
                  <span>{day.label}</span>
                  <span>
                    {day.items.length} {day.items.length === 1 ? "service" : "services"}
                  </span>
                </h2>
                <div className="overflow-hidden rounded-[18px] border bg-card">
                  {day.items.map((entry, index) => (
                    <WorkRow key={entry.id} entry={entry} first={index === 0} open={openId === entry.id} onToggle={() => setOpenId(openId === entry.id ? null : entry.id)} />
                  ))}
                </div>
              </section>
            ))}
          </div>
        )
      ) : null}

      <Pager pagination={work.data?.pagination} onPage={setPage} noun="service" />
      <p className="mt-1 text-center text-xs text-muted-foreground">Your share follows each service&apos;s split. Forgot something? Open the visit from Today within 24 hours.</p>
    </div>
  );
}

function HeaderFigure({ value, label, gold = false }: { value: number | undefined; label: string; gold?: boolean }) {
  return (
    <div className={cn("rounded-2xl p-3", gold ? "bg-gold/15" : "bg-white/[0.07]")}>
      <p className={cn("font-heading text-[22px] font-extrabold tabular-nums", gold && "text-[#f5e3b3]")}>{value ?? "-"}</p>
      <p className={cn("text-xs", gold ? "text-[#e8d9a8]" : "text-[#cdbfd6]")}>{label}</p>
    </div>
  );
}

function WorkRow({ entry, first, open, onToggle }: { entry: MyWorkEntry; first: boolean; open: boolean; onToggle: () => void }) {
  const auth = useAuth();
  const myId = auth.me?.user.employee_profile?.id ?? null;
  const share = entry.my_share_bp ?? 10_000;
  const team = entry.contributors
    .filter((person) => person.employee_id !== myId)
    .map((person) => person.name.split(/\s+/)[0])
    .join(", ");

  return (
    <div className={first ? "" : "border-t border-[#f3eff6]"}>
      <button type="button" onClick={onToggle} aria-expanded={open} className="flex min-h-16 w-full items-center gap-3 px-3.5 py-2.5 text-left">
        <span className={cn("flex size-[46px] shrink-0 items-center justify-center rounded-full text-xs font-extrabold", share >= 10_000 ? "bg-[#faf1da] text-[#6e5214]" : "bg-[#f3eef7] text-primary")}>
          {formatBasisPoints(share)}
        </span>
        <span className="min-w-0 flex-1">
          <span className="block font-semibold">{entry.item_name}</span>
          <span className="block text-xs text-muted-foreground">
            {entry.order.customer_name} · {timeOf(entry.submitted_at)}
          </span>
        </span>
        <ChevronDown className={cn("size-4 text-muted-foreground transition-transform", open && "rotate-180")} aria-hidden />
      </button>
      {open ? (
        <dl className="mx-3.5 mb-3.5 flex flex-col gap-2 rounded-xl bg-[#faf8fc] p-3 text-[13px]">
          <div className="flex justify-between gap-3">
            <dt className="text-muted-foreground">Visit</dt>
            <dd className="font-semibold tabular-nums">{entry.order.reference}</dd>
          </div>
          <div className="flex justify-between gap-3">
            <dt className="text-muted-foreground">Worked with</dt>
            <dd className="text-right font-semibold">{team || "Just you"}</dd>
          </div>
          <div className="flex justify-between gap-3">
            <dt className="text-muted-foreground">Status</dt>
            <dd className={cn("font-semibold", entry.order.status === "finalised" ? "text-success" : STATUS[entry.status].className)}>
              {entry.status === "confirmed" ? (entry.order.status === "finalised" ? "Billed" : entry.order.status === "open" ? "Open visit" : STATUS[entry.status].label) : STATUS[entry.status].label}
            </dd>
          </div>
        </dl>
      ) : null}
    </div>
  );
}

function byDay(entries: MyWorkEntry[]): { key: string; label: string; items: MyWorkEntry[] }[] {
  const days: { key: string; label: string; items: MyWorkEntry[] }[] = [];

  for (const entry of entries) {
    const key = dayKey(new Date(entry.submitted_at));
    const day = days.find((existing) => existing.key === key);

    if (day) {
      day.items.push(entry);
    } else {
      days.push({ key, label: dayLabel(key), items: [entry] });
    }
  }

  return days;
}

const LAGOS = "Africa/Lagos";

function dayKey(date: Date): string {
  return new Intl.DateTimeFormat("en-CA", { timeZone: LAGOS }).format(date);
}

function dayLabel(key: string): string {
  const today = dayKey(new Date());
  const yesterday = dayKey(new Date(Date.now() - 86_400_000));

  if (key === today) {
    return "Today";
  }

  if (key === yesterday) {
    return "Yesterday";
  }

  const [year, month, day] = key.split("-").map(Number);

  return new Intl.DateTimeFormat("en-NG", { weekday: "long", day: "numeric", month: "long", timeZone: "UTC" }).format(new Date(Date.UTC(year, month - 1, day)));
}

function timeOf(iso: string): string {
  return new Intl.DateTimeFormat("en-NG", { hour: "2-digit", minute: "2-digit", hour12: false, timeZone: LAGOS }).format(new Date(iso));
}
