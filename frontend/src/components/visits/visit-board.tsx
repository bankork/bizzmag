"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { CircleCheck, Clock, Plus, Scissors, Search, ShieldAlert } from "lucide-react";
import { cn } from "cn";
import { EmptyState, IconChip, UnderlineTab, UnderlineTabs, initials, type Tone } from "@/components/shared/kit";
import { Alert } from "@/components/ui/alert";
import { Skeleton } from "@/components/ui/skeleton";
import type { Order } from "@/lib/api/types";
import { useOrders, type OrderFilters } from "@/lib/api/visits";
import { useAreaLinks } from "@/lib/area-links";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatKobo } from "@/lib/money";
import { timeOpen } from "@/lib/visits";

type Show = NonNullable<OrderFilters["status"]>;

const TABS: { key: Show; label: string; everyone?: boolean }[] = [
  { key: "open", label: "Open", everyone: true },
  { key: "billed_today", label: "Billed today" },
  { key: "owed", label: "Billed, money owed" },
  { key: "finalised", label: "All billed" },
  { key: "cancelled", label: "Cancelled" },
  { key: "all", label: "All visits" },
];

/** A visit open this long is shown in amber. */
const LATE_MINUTES = 120;

/**
 * Visits board, as the bizzmag design: every open visit, oldest first, with
 * how long it has been open and where each service stands (FR-ORD-015,
 * SRS §8.3). It refreshes by itself every minute.
 */
export function VisitBoard() {
  const auth = useAuth();
  const params = useSearchParams();
  const initial: Show = params.get("show") === "owed" ? "owed" : "open";
  const [search, setSearch] = useState("");
  const [filters, setFilters] = useState<OrderFilters>({ status: initial, q: "", page: 1 });
  const orders = useOrders(filters);
  const open = useOrders({ status: "open", q: "", page: 1 });
  const now = useNow();
  const tabs = TABS.filter((tab) => tab.everyone || auth.can("order.view_all"));

  // Search as you type, a moment after the last key.
  useEffect(() => {
    const timer = setTimeout(() => setFilters((current) => (current.q === search.trim() ? current : { ...current, q: search.trim(), page: 1 })), 300);

    return () => clearTimeout(timer);
  }, [search]);

  const openVisits = open.data?.orders ?? [];
  const stats: { label: string; value: number; icon: typeof Scissors; tone: Tone }[] = [
    { label: "Open visits", value: openVisits.length, icon: Scissors, tone: "plum" },
    { label: "Waiting on staff", value: openVisits.filter((visit) => visit.progress.waiting > 0).length, icon: Clock, tone: "amber" },
    { label: "Need a supervisor", value: openVisits.filter((visit) => visit.progress.disputed + visit.progress.pending_approval > 0).length, icon: ShieldAlert, tone: "red" },
    { label: "Ready to bill", value: openVisits.filter(readyToBill).length, icon: CircleCheck, tone: "green" },
  ];
  const list = orders.data?.orders ?? [];

  return (
    <div className="flex flex-col gap-[22px]">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="min-w-0">
          <h1 className="font-heading text-2xl font-extrabold tracking-[-0.02em] sm:text-[30px]">Visits</h1>
          <p className="mt-1 text-muted-foreground">Oldest first. The board refreshes by itself every minute.</p>
        </div>
        <div className="flex flex-[1_1_360px] flex-wrap justify-end gap-2.5">
          <form
            role="search"
            className="relative flex-[1_1_260px] sm:max-w-sm"
            onSubmit={(event) => {
              event.preventDefault();
              setFilters((current) => ({ ...current, q: search.trim(), page: 1 }));
            }}
          >
            <Search className="pointer-events-none absolute top-3.5 left-3.5 size-[17px] text-muted-foreground" aria-hidden />
            <label htmlFor="visit-search" className="sr-only">
              Search visits
            </label>
            <input
              id="visit-search"
              placeholder="Name or reference"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
              className="h-11 w-full rounded-xl border border-input bg-card pr-3.5 pl-10 outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/12"
            />
          </form>
          {auth.can("order.create") ? (
            <Link
              href="/desk/visits/new/"
              className="inline-flex h-11 items-center gap-2 rounded-xl bg-primary px-[18px] font-semibold text-primary-foreground shadow-[0_10px_24px_-14px_rgba(91,42,134,0.8)] hover:bg-[#4a1f70]"
            >
              <Plus className="size-[18px]" strokeWidth={2.2} aria-hidden />
              New visit
            </Link>
          ) : null}
        </div>
      </div>

      <ul aria-label="At a glance" className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {stats.map((stat) => (
          <li key={stat.label} className="flex items-center gap-3 rounded-2xl border bg-card px-4 py-3.5">
            <IconChip icon={stat.icon} tone={stat.tone} />
            <span>
              <span className="block font-heading text-[22px] leading-tight font-extrabold tabular-nums">{open.isPending ? "…" : stat.value}</span>
              <span className="block text-xs text-muted-foreground">{stat.label}</span>
            </span>
          </li>
        ))}
      </ul>

      <UnderlineTabs label="Show">
        {tabs.map((tab) => (
          <UnderlineTab key={tab.key} active={filters.status === tab.key} count={tab.key === "open" && open.data ? openVisits.length : undefined} onClick={() => setFilters((current) => ({ ...current, status: tab.key, page: 1 }))}>
            {tab.label}
          </UnderlineTab>
        ))}
      </UnderlineTabs>

      {orders.isError ? <Alert variant="destructive">{orders.error.message}</Alert> : null}

      {orders.isPending ? (
        <div className="grid grid-cols-[repeat(auto-fill,minmax(300px,1fr))] gap-4">
          {Array.from({ length: 6 }, (_, index) => (
            <Skeleton key={index} className="h-48 rounded-[18px]" />
          ))}
        </div>
      ) : list.length === 0 ? (
        <EmptyState icon={filters.q ? Search : Scissors} title={filters.q ? "No visit matches this" : filters.status === "open" ? "No open visits" : "No visits here"}>
          {filters.q ? "Try part of a name, or the last digits of the reference." : filters.status === "open" ? "Start one with New visit." : "Choose another list above."}
        </EmptyState>
      ) : (
        <ul aria-label="Visits" aria-busy={orders.isFetching} className="grid grid-cols-[repeat(auto-fill,minmax(300px,1fr))] gap-4">
          {list.map((order) => (
            <li key={order.id}>
              <VisitCard order={order} now={now} />
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function readyToBill(visit: Order): boolean {
  const { services, recorded, disputed, waiting, pending_approval: pending } = visit.progress;

  return services > 0 && recorded === services && disputed + waiting + pending === 0;
}

const AVATAR_COLOURS = ["bg-primary text-white", "bg-[#b08ad0] text-gold-foreground", "bg-gold text-gold-foreground"];

function VisitCard({ order, now }: { order: Order; now: Date }) {
  const links = useAreaLinks();
  const { services, recorded, disputed, waiting, pending_approval: pending } = order.progress;
  const live = order.items.filter((item) => item.status !== "cancelled" && item.status !== "rejected");
  const percent = services > 0 ? Math.round((recorded / services) * 100) : 0;
  const minutes = (now.getTime() - new Date(order.opened_at).getTime()) / 60_000;
  const late = order.status === "open" && minutes >= LATE_MINUTES;
  const people = staffOn(order);
  const amount = order.status === "finalised" ? (order.invoice?.total_kobo ?? order.payment?.total_kobo) : order.subtotal_kobo;

  return (
    <Link
      href={links.visit(order.id)}
      className="flex h-full flex-col gap-3.5 rounded-[18px] border bg-card p-[18px] shadow-[0_1px_2px_rgba(30,14,38,0.04)] transition-[transform,box-shadow,border-color] hover:-translate-y-0.5 hover:border-[#c9b4da] hover:shadow-[0_14px_30px_-16px_rgba(46,16,66,0.3)]"
    >
      <div className="flex items-start gap-3">
        <span aria-hidden className="flex size-[42px] shrink-0 items-center justify-center rounded-full bg-muted text-sm font-bold text-primary">
          {initials(order.customer_name)}
        </span>
        <span className="min-w-0 flex-1">
          <span className="block truncate text-[15px] font-bold">{order.customer_name}</span>
          <span className="block text-xs text-muted-foreground tabular-nums">{order.status === "finalised" && order.invoice ? order.invoice.number : order.reference}</span>
        </span>
        <span className={cn("inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold", late ? "bg-warning-soft text-warning" : "bg-[#f6f3f8] text-[#5a4e60]")}>
          <Clock className="size-[13px]" aria-hidden />
          {order.status === "open" ? timeOpen(order.opened_at, now) : order.status === "cancelled" ? "Cancelled" : "Billed"}
        </span>
      </div>

      <p className="line-clamp-2 text-sm text-[#3d3342]">{live.map((item) => (item.quantity > 1 ? `${item.name} x${item.quantity}` : item.name)).join(". ") || "No items"}</p>

      {services > 0 ? (
        <div className="flex flex-col gap-1.5">
          <div className="flex justify-between text-xs text-muted-foreground">
            <span>
              {recorded} of {services} service{services === 1 ? "" : "s"} recorded
            </span>
            <span className="tabular-nums">{percent}%</span>
          </div>
          <span className="block h-1.5 rounded-full bg-[#f1ecf4]" aria-hidden>
            <span className={cn("block h-1.5 rounded-full", percent === 100 ? "bg-success" : "bg-gold")} style={{ width: `${percent}%` }} />
          </span>
        </div>
      ) : null}

      <div className="flex flex-wrap gap-1.5">
        {services > 0 && recorded === services && order.status === "open" ? <Chip tone="green">{`${recorded} of ${services} done`}</Chip> : null}
        {waiting > 0 ? <Chip tone="plum">{`${waiting} waiting`}</Chip> : null}
        {disputed > 0 ? <Chip tone="amber">{`${disputed} disputed`}</Chip> : null}
        {pending > 0 ? <Chip tone="amber">{`${pending} waiting for approval`}</Chip> : null}
        <PaymentChips order={order} />
        {order.status === "cancelled" ? <Chip tone="red">Cancelled</Chip> : null}
      </div>

      <div className="mt-auto flex items-center justify-between border-t border-[#f3eff6] pt-3">
        <span className="flex">
          {people.slice(0, 4).map((name, index) => (
            <span key={name} title={name} className={cn("flex size-[30px] items-center justify-center rounded-full border-2 border-card text-[11px] font-bold", index > 0 && "-ml-2", AVATAR_COLOURS[index % 3])}>
              {initials(name)}
            </span>
          ))}
          {people.length === 0 ? <span className="text-xs text-muted-foreground">Nobody assigned yet</span> : null}
        </span>
        {amount !== undefined && amount !== null ? <span className="font-heading text-base font-extrabold tabular-nums">{order.status === "cancelled" ? formatKobo(0) : formatKobo(amount)}</span> : null}
      </div>
    </Link>
  );
}

/** Everyone on the visit: who recorded the work, then who is assigned. */
function staffOn(order: Order): string[] {
  const names: string[] = [];

  for (const item of order.items) {
    for (const person of item.work?.contributors ?? []) {
      if (!names.includes(person.name)) names.push(person.name);
    }

    for (const person of item.assigned) {
      if (!names.includes(person.name)) names.push(person.name);
    }
  }

  return names;
}

function Chip({ tone, children }: { tone: "green" | "plum" | "amber" | "red" | "gold"; children: string }) {
  const tones = {
    green: "bg-success-soft text-success",
    plum: "bg-muted text-primary",
    amber: "bg-warning-soft text-warning",
    red: "bg-danger-soft text-[#a1202a]",
    gold: "bg-gold-soft text-[#7a5a12]",
  };

  return <span className={cn("inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold", tones[tone])}>{children}</span>;
}

/**
 * What has been paid (FR-PAY-012): the payment status on a billed visit,
 * with what is still owed, and a part payment already taken on an open one.
 */
function PaymentChips({ order }: { order: Order }) {
  const payment = order.payment;

  if (!payment) {
    return null;
  }

  if (payment.status !== null) {
    return (
      <>
        <Chip tone={payment.status === "paid" ? "green" : payment.status === "partially_paid" ? "amber" : "red"}>{payment.status === "paid" ? "Paid" : payment.status === "partially_paid" ? "Part paid" : "Unpaid"}</Chip>
        {payment.balance_kobo ? <Chip tone="gold">{`${formatKobo(payment.balance_kobo)} owed`}</Chip> : null}
      </>
    );
  }

  return payment.paid_kobo > 0 ? <Chip tone="gold">{`${formatKobo(payment.paid_kobo)} paid`}</Chip> : null;
}

/** The current time, ticking once a minute, for "open for 25 min". */
export function useNow(): Date {
  const [now, setNow] = useState(() => new Date());

  useEffect(() => {
    const timer = window.setInterval(() => setNow(new Date()), 60_000);

    return () => window.clearInterval(timer);
  }, []);

  return now;
}

