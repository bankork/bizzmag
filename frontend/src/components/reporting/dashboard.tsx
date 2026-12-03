"use client";

import Link from "next/link";
import { useState, type ReactNode } from "react";
import {
  ArrowLeftRight,
  ArrowRight,
  Check,
  CircleMinus,
  Clock,
  Download,
  MoonStar,
  Receipt,
  RotateCcw,
  Scissors,
  Tag,
  TriangleAlert,
  Undo2,
  Wallet,
  type LucideIcon,
} from "lucide-react";
import { cn } from "cn";
import { PeriodPicker } from "@/components/reporting/period-picker";
import { Avatar, IconChip, Panel, Pill, type Tone } from "@/components/shared/kit";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Skeleton } from "@/components/ui/skeleton";
import { useDashboard } from "@/lib/api/reporting";
import type { Dashboard as DashboardData, ExceptionRow, PeriodQuery } from "@/lib/api/types";
import { useAreaLinks } from "@/lib/area-links";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatBusinessDay, formatDateTime } from "@/lib/format";
import { formatKobo, formatKoboCompact } from "@/lib/money";

const METHODS = [
  { key: "cash", label: "Cash", colour: "bg-primary" },
  { key: "pos", label: "POS", colour: "bg-gold" },
  { key: "transfer", label: "Bank transfer", colour: "bg-info" },
] as const;

const AGE_LABELS: Record<string, string> = { "0-7": "Up to a week", "8-30": "8 to 30 days", "31-60": "31 to 60 days", "61+": "Over 60 days" };

type Filter = "all" | "high" | "bills" | "money";

const FILTERS: { key: Filter; label: string; test: (item: ExceptionRow) => boolean }[] = [
  { key: "all", label: "All", test: () => true },
  { key: "high", label: "High priority", test: (item) => item.high_priority },
  { key: "bills", label: "Bills", test: (item) => !isMoney(item) },
  { key: "money", label: "Money and closings", test: isMoney },
];

function isMoney(item: ExceptionRow): boolean {
  return ["REV", "REF", "CLS", "TRF"].includes(item.code);
}

const KIND: Record<string, { icon: LucideIcon; tone: Tone }> = {
  DSC: { icon: Tag, tone: "plum" },
  CAN: { icon: CircleMinus, tone: "plum" },
  REV: { icon: Undo2, tone: "plum" },
  REF: { icon: RotateCcw, tone: "plum" },
  CLS: { icon: MoonStar, tone: "amber" },
  TRF: { icon: ArrowLeftRight, tone: "amber" },
};

/**
 * The owner dashboard (FR-DASH-001 to 005, 009 to 015), laid out as the
 * bizzmag design. Billed, collected and outstanding are always labelled
 * apart (BR-050): billed is dated at the bill, collected at the payment,
 * outstanding is what is owed today.
 *
 * `aside` is placed at the foot of the right-hand column (the admin home
 * puts its quick actions there).
 */
export function Dashboard({ aside }: { aside?: ReactNode }) {
  const auth = useAuth();
  const [period, setPeriod] = useState<PeriodQuery>({ period: "today" });
  const dashboard = useDashboard(period);
  const data = dashboard.data;
  const firstName = auth.me?.user.name.split(/\s+/)[0] ?? "";

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <p className="mb-1 text-[13px] font-semibold tracking-[0.04em] text-gold-text uppercase">{data ? longDay(data.today) : " "}</p>
          <h1 className="font-heading text-[30px] leading-tight font-extrabold tracking-tight">
            {greeting()}
            {firstName ? `, ${firstName}` : ""}
          </h1>
          <p className="mt-1 text-muted-foreground">{data ? `${periodName(data)}. Billed, collected and owed are counted apart.` : "Billed, collected and owed are counted apart."}</p>
        </div>
        <div className="flex flex-wrap items-start gap-2.5">
          <PeriodPicker value={period} onChange={setPeriod} />
          {auth.can("report.financial") ? (
            <Link href="/admin/reports/" className="inline-flex h-11 items-center gap-2 rounded-xl border border-input bg-card px-3.5 font-semibold text-accent-foreground hover:bg-muted">
              <Download className="size-4" aria-hidden />
              Export
            </Link>
          ) : null}
        </div>
      </div>

      {dashboard.isError ? <Alert variant="destructive">{dashboard.error.message}</Alert> : null}
      {dashboard.isPending ? (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className="h-36 rounded-[18px]" />
          ))}
        </div>
      ) : null}
      {data ? <DashboardBody data={data} aside={aside} /> : aside ? <div className="max-w-md">{aside}</div> : null}
    </div>
  );
}

function greeting(): string {
  const hour = new Date().getHours();

  return hour < 12 ? "Good morning" : hour < 17 ? "Good afternoon" : "Good evening";
}

function longDay(day: string): string {
  const [year, month, date] = day.split("-").map(Number);

  return new Intl.DateTimeFormat("en-GB", { weekday: "long", day: "numeric", month: "long", year: "numeric", timeZone: "UTC" }).format(new Date(Date.UTC(year, month - 1, date)));
}

function periodName(data: DashboardData): string {
  const { from, to } = data.period;

  return from === to ? formatBusinessDay(from) : `${formatBusinessDay(from)} to ${formatBusinessDay(to)}`;
}

function DashboardBody({ data, aside }: { data: DashboardData; aside?: ReactNode }) {
  const { figures, activity } = data;

  return (
    <>
      <ul aria-label="Money" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Kpi label="Billed" icon={Receipt} value={formatKoboCompact(figures.billed_kobo)} note={`${figures.invoices} bill${figures.invoices === 1 ? "" : "s"}, dated at the bill`} testId="billed" />
        <Kpi label="Collected" icon={Wallet} value={formatKoboCompact(figures.collected_kobo)} note="Payments less refunds, dated at the payment" testId="collected" dark />
        <Kpi
          label="Outstanding today"
          icon={Clock}
          value={formatKoboCompact(figures.outstanding_kobo)}
          note={`Owed on ${figures.outstanding_invoices} bill${figures.outstanding_invoices === 1 ? "" : "s"}, whatever the period`}
          testId="outstanding"
        />
        <Kpi
          label="Open visits now"
          icon={Scissors}
          value={String(activity.open_visits.total)}
          note={activity.waiting > 0 ? `${activity.waiting} service${activity.waiting === 1 ? "" : "s"} waiting on staff` : "No service waiting on staff"}
          testId="open-visits"
        />
      </ul>

      <div className="flex flex-wrap items-start gap-4">
        <div className="flex min-w-0 flex-[999_1_520px] flex-col gap-4">
          <NeedsAttention data={data} />
          <div className="flex flex-wrap gap-4">
            <WhoDidTheWork data={data} />
            <EndOfDay data={data} />
          </div>
        </div>

        <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-4">
          <MoneyByMethod data={data} />
          <OwedByAge data={data} />
          {aside}
        </div>
      </div>

      <MoreForThePeriod data={data} />
    </>
  );
}

function Kpi({ label, icon: Icon, value, note, testId, dark = false }: { label: string; icon: LucideIcon; value: string; note: string; testId: string; dark?: boolean }) {
  return (
    <li
      className={cn(
        "flex flex-col gap-2.5 rounded-[18px] p-5 transition-[transform,box-shadow] hover:-translate-y-0.5 hover:shadow-[0_10px_30px_-12px_rgba(46,16,66,0.28)]",
        dark ? "bg-sidebar text-white" : "border bg-card",
      )}
    >
      <span className="flex items-center justify-between gap-2">
        <span className={cn("text-[13px] font-semibold", dark ? "text-[#e8d9a8]" : "text-muted-foreground")}>{label}</span>
        <span className={cn("flex size-9 items-center justify-center rounded-xl", dark ? "bg-gold/15 text-gold" : "bg-muted text-primary")} aria-hidden>
          <Icon className="size-[18px]" />
        </span>
      </span>
      <span className="font-heading text-[30px] leading-none font-extrabold tracking-tight tabular-nums" data-testid={testId}>
        {value}
      </span>
      <span className={cn("text-xs", dark ? "text-[#cdbfd6]" : "text-muted-foreground")}>{note}</span>
    </li>
  );
}

function NeedsAttention({ data }: { data: DashboardData }) {
  const links = useAreaLinks();
  const [filter, setFilter] = useState<Filter>("all");
  const items = data.attention.items;
  const shown = items.filter(FILTERS.find((candidate) => candidate.key === filter)!.test);

  return (
    <section aria-labelledby="attention-title" className="overflow-hidden rounded-[18px] border bg-card">
      <div className="flex flex-wrap items-start justify-between gap-3 px-5 pt-5 pb-3">
        <div>
          <h2 id="attention-title" className="flex items-center gap-2.5 font-heading text-lg font-bold">
            Review queue
            <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums", data.attention.count > 0 ? "bg-danger-soft text-[#a1202a]" : "bg-success-soft text-success")}>{data.attention.count}</span>
          </h2>
          <p className="mt-1 text-[13px] text-muted-foreground">Exceptions, changed prices, refunds, end-of-day differences and transfers not received.</p>
        </div>
        <Link href="/admin/review-queue/" className="inline-flex items-center gap-1 text-[13px] font-semibold text-primary hover:text-accent-foreground">
          See all <ArrowRight className="size-3.5" aria-hidden />
        </Link>
      </div>
      <div role="group" aria-label="Filter" className="flex flex-wrap gap-1.5 border-b border-[#f0ebf3] px-5 pb-3.5">
        {FILTERS.map((candidate) => (
          <Pill key={candidate.key} active={filter === candidate.key} count={items.filter(candidate.test).length} onClick={() => setFilter(candidate.key)}>
            {candidate.label}
          </Pill>
        ))}
      </div>
      {shown.length === 0 ? (
        <div className="flex flex-col items-center gap-2 px-5 py-10 text-center">
          <IconChip icon={Check} tone="green" className="rounded-full" />
          <p className="font-semibold">Nothing waiting here</p>
          <p className="text-[13px] text-muted-foreground">Everything in this view has been reviewed.</p>
        </div>
      ) : (
        <ul aria-label="Review queue">
          {shown.map((item) => {
            const kind = KIND[item.code] ?? { icon: TriangleAlert, tone: item.high_priority ? "red" : "plum" };
            const href = item.order ? links.visit(item.order.id) : item.closing_id ? "/admin/closings/" : "/admin/review-queue/";

            return (
              <li key={`${item.subject_type}-${item.subject_id}`} className="flex items-center gap-3.5 border-b border-[#f5f1f7] px-5 py-3.5 last:border-0 hover:bg-[#fbf8fd]">
                <IconChip icon={kind.icon} tone={item.high_priority ? "red" : kind.tone} />
                <div className="min-w-0 flex-1">
                  <p className="flex flex-wrap items-center gap-2 font-semibold">
                    {item.label}
                    {item.high_priority ? <Badge variant="danger">High priority</Badge> : null}
                  </p>
                  <p className="mt-0.5 text-[13px] text-muted-foreground">
                    {item.item_name ? `${item.item_name}. ` : ""}
                    {item.detail}
                  </p>
                  <p className="mt-0.5 text-xs text-[#7a6e80]">
                    {item.order ? <span className="font-semibold text-primary tabular-nums">{item.order.reference}</span> : item.closing_id ? <span className="font-semibold text-primary">End of day</span> : null}
                    {item.by ? ` · ${item.by}` : ""} · {formatDateTime(item.at)}
                  </p>
                </div>
                <Link href={href} className="inline-flex h-9 shrink-0 items-center rounded-[10px] border border-input bg-card px-3.5 text-[13px] font-semibold text-accent-foreground hover:bg-muted">
                  Review
                </Link>
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}

function WhoDidTheWork({ data }: { data: DashboardData }) {
  const top = data.staff.top;
  const most = Math.max(1, ...top.map((person) => person.allocated_kobo));

  return (
    <Panel
      className="flex-[1_1_280px]"
      title="Who did the work"
      description={
        <>
          <span className="font-semibold text-foreground tabular-nums" data-testid="staff-allocated">
            {formatKobo(data.staff.allocated_kobo)}
          </span>{" "}
          to {data.staff.people} {data.staff.people === 1 ? "person" : "people"} for {data.staff.services} services, shared work split by rule.
        </>
      }
    >
      {top.length === 0 ? (
        <p className="text-[13px] text-muted-foreground">No work recorded on bills of this period yet.</p>
      ) : (
        <ul aria-label="Top staff" className="flex flex-col gap-3">
          {top.map((person) => (
            <li key={person.employee_id} className="flex items-center gap-3">
              <Avatar name={person.name} />
              <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                <div className="flex justify-between gap-2 text-[13px]">
                  <span className="truncate font-semibold">{person.name}</span>
                  <span className="shrink-0 text-muted-foreground tabular-nums">
                    {person.services} · {formatKoboCompact(person.allocated_kobo)}
                  </span>
                </div>
                <span className="block h-1.5 rounded-full bg-[#f1ecf4]" aria-hidden>
                  <span className="block h-1.5 rounded-full bg-primary" style={{ width: `${Math.max(4, (person.allocated_kobo / most) * 100)}%` }} />
                </span>
              </div>
            </li>
          ))}
        </ul>
      )}
      <Link href="/admin/performance/" className="mt-3 inline-flex items-center gap-1 text-[13px] font-semibold text-primary">
        Everyone <ArrowRight className="size-3.5" aria-hidden />
      </Link>
    </Panel>
  );
}

function EndOfDay({ data }: { data: DashboardData }) {
  const { closings } = data;

  return (
    <Panel
      className="flex-[1_1_280px]"
      title="End of day"
      description={`${closings.by_status.approved} approved, ${closings.by_status.submitted} waiting for approval, ${closings.by_status.draft} not submitted.`}
      bodyClassName="flex flex-col gap-2.5"
    >
      {closings.overdue_drafts.length > 0 ? (
        <Alert variant="warning">Not submitted: {closings.overdue_drafts.map((draft) => `${draft.person} (${formatBusinessDay(draft.business_day)})`).join(", ")}.</Alert>
      ) : null}
      {closings.with_discrepancy.length > 0 ? (
        <ul aria-label="Closings that do not match" className="flex flex-col gap-2.5">
          {closings.with_discrepancy.slice(0, 4).map((closing) => (
            <li key={closing.id} className="flex items-center gap-3 rounded-xl border border-[#f3deb6] bg-[#fff8ec] p-3">
              <IconChip icon={TriangleAlert} tone="amber" size="sm" className="rounded-full" />
              <div className="min-w-0 flex-1">
                <p className="truncate text-[13px] font-semibold">{closing.person}</p>
                <p className="text-xs text-warning">
                  {formatBusinessDay(closing.business_day)}, {closing.status === "approved" ? "approved" : closing.status === "submitted" ? "waiting for approval" : "not submitted"}
                </p>
              </div>
              <span className={cn("font-bold tabular-nums", closing.discrepancy_kobo < 0 && "text-[#a1202a]")}>{formatKobo(closing.discrepancy_kobo)}</span>
            </li>
          ))}
        </ul>
      ) : (
        <div className="flex items-center gap-3 rounded-xl border border-[#d4ecdf] bg-[#f6fbf8] p-3">
          <IconChip icon={Check} tone="green" size="sm" className="rounded-full" />
          <p className="text-[13px] font-semibold text-success">Every submitted closing matched.</p>
        </div>
      )}
      <Link href="/admin/closings/" className="inline-flex h-10 items-center justify-center rounded-xl bg-primary font-semibold text-primary-foreground hover:bg-[#4a1f70]">
        Review closings
      </Link>
    </Panel>
  );
}

function MoneyByMethod({ data }: { data: DashboardData }) {
  const collected = METHODS.reduce((total, method) => total + Math.max(0, data.by_method[method.key].collected_kobo), 0);
  const givenBack = METHODS.reduce((total, method) => total + data.by_method[method.key].reversed_kobo + data.by_method[method.key].refunded_kobo, 0);

  return (
    <Panel title="Money by method" description="Collected in the period, after refunds." bodyClassName="flex flex-col gap-4">
      <div aria-hidden className="flex h-3 gap-[3px] overflow-hidden rounded-md bg-[#f1ecf4]">
        {collected > 0
          ? METHODS.map((method) => {
              const share = Math.max(0, data.by_method[method.key].collected_kobo) / collected;

              return share > 0 ? <span key={method.key} className={cn("h-full", method.colour)} style={{ width: `${share * 100}%` }} /> : null;
            })
          : null}
      </div>
      <table className="w-full text-[13px]" aria-label="Money by method">
        <thead className="sr-only">
          <tr>
            <th>Method</th>
            <th>Share</th>
            <th>Received</th>
            <th>Given back</th>
            <th>Collected</th>
          </tr>
        </thead>
        <tbody>
          {METHODS.map((method) => {
            const row = data.by_method[method.key];

            return (
              <tr key={method.key} className="border-b border-[#f3eff6] last:border-0">
                <th scope="row" className="py-2.5 text-left font-medium">
                  <span className={cn("mr-2 inline-block size-2 rounded-full align-middle", method.colour)} aria-hidden />
                  {method.label}
                </th>
                <td className="py-2.5 text-right text-muted-foreground tabular-nums">{collected > 0 ? `${Math.round((Math.max(0, row.collected_kobo) / collected) * 100)}%` : "0%"}</td>
                <td className="sr-only">{formatKobo(row.received_kobo)}</td>
                <td className="sr-only">{formatKobo(row.reversed_kobo + row.refunded_kobo)}</td>
                <td className="py-2.5 text-right font-bold tabular-nums">{formatKobo(row.collected_kobo)}</td>
              </tr>
            );
          })}
        </tbody>
      </table>
      <p className="text-xs text-muted-foreground">
        Given back in the period: <strong className="text-foreground tabular-nums">{formatKobo(givenBack)}</strong> in reversals and refunds.
      </p>
    </Panel>
  );
}

function OwedByAge({ data }: { data: DashboardData }) {
  const most = Math.max(1, ...data.outstanding_by_age.map((age) => age.balance_kobo));

  return (
    <Panel title="Owed, by how long" description="Counted from the day of the bill." bodyClassName="flex flex-col gap-3.5">
      <ul aria-label="Owed by age" className="flex flex-col gap-3">
        {data.outstanding_by_age.map((age) => (
          <li key={age.age} className="grid grid-cols-[96px_minmax(0,1fr)_auto] items-center gap-3 text-[13px]">
            <span>{AGE_LABELS[age.age] ?? age.age}</span>
            <span className="block h-2 rounded bg-[#f1ecf4]" aria-hidden>
              <span className="block h-2 rounded bg-primary" style={{ width: `${age.balance_kobo === 0 ? 0 : Math.max(3, (age.balance_kobo / most) * 100)}%` }} />
            </span>
            <span className="text-right font-semibold tabular-nums">
              {formatKoboCompact(age.balance_kobo)} <span className="font-normal text-[#7a6e80]">({age.invoices})</span>
            </span>
          </li>
        ))}
      </ul>
      <Link href="/admin/invoices/?show=owed" className="text-[13px] font-semibold text-primary">
        Every bill with a balance
      </Link>
    </Panel>
  );
}

/** The rest of the figures for the period, in the same cards. */
function MoreForThePeriod({ data }: { data: DashboardData }) {
  const links = useAreaLinks();

  return (
    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
      <Panel title="Bank transfers" description={`Not confirmed after ${data.transfers.alert_days} days, and not received in the period.`} bodyClassName="flex flex-col gap-3 text-[13px]">
        <p>
          <strong className="tabular-nums">{data.transfers.unverified}</strong> waiting too long ({formatKobo(data.transfers.unverified_kobo)}). <strong className="tabular-nums">{data.transfers.rejected}</strong> not received (
          {formatKobo(data.transfers.rejected_kobo)}).
        </p>
        {data.transfers.oldest.length > 0 ? (
          <ul aria-label="Transfers waiting too long" className="flex flex-col gap-2">
            {data.transfers.oldest.map((transfer) => (
              <li key={transfer.payment_id} className="flex items-center justify-between gap-2">
                <span className="min-w-0">
                  <span className="block truncate font-semibold">
                    {formatKobo(transfer.amount_kobo)}, {transfer.external_reference ?? "no reference"}
                  </span>
                  <span className="block truncate text-xs text-muted-foreground">
                    {transfer.customer_name}, taken by {transfer.recorded_by}
                  </span>
                </span>
                <Badge variant="warning">{transfer.days_waiting} days</Badge>
              </li>
            ))}
          </ul>
        ) : null}
        <Link href="/admin/transfers/" className="font-semibold text-primary">
          Transfers
        </Link>
      </Panel>

      <Panel title="Visits and services" description="Open visits now; services recorded in the period." bodyClassName="flex flex-col gap-2 text-[13px]">
        <p>
          {data.activity.open_visits.today} open from today, {data.activity.open_visits.yesterday} from yesterday, {data.activity.open_visits.older} older.
        </p>
        <p>
          <strong className="tabular-nums">{data.activity.performed}</strong> services recorded.
        </p>
        {data.activity.top_services.length > 0 ? (
          <ol aria-label="Most recorded services" className="flex flex-col gap-1">
            {data.activity.top_services.map((service) => (
              <li key={service.name} className="flex justify-between gap-2">
                <span className="truncate">{service.name}</span>
                <span className="text-muted-foreground tabular-nums">{service.count}</span>
              </li>
            ))}
          </ol>
        ) : null}
      </Panel>

      <Panel title="Discounts and tax" description="On the bills of the period." bodyClassName="flex flex-col gap-2 text-[13px]">
        <p>
          Discounts <strong className="tabular-nums">{formatKobo(data.discounts_and_tax.discount_kobo)}</strong> on {data.discounts_and_tax.invoices_with_discount} of {data.discounts_and_tax.invoices} bills.
        </p>
        <p>
          Tax <strong className="tabular-nums">{formatKobo(data.discounts_and_tax.tax_kobo)}</strong>.
        </p>
        <Link href="/admin/reports/?report=discounts-tax" className="font-semibold text-primary">
          Bill by bill
        </Link>
      </Panel>

      <Panel title="Bonuses" description="Waiting and approved now; paid in the period." bodyClassName="flex flex-col gap-2 text-[13px]">
        <p>
          Waiting for approval: <strong className="tabular-nums">{formatKobo(data.bonuses.calculated.kobo)}</strong> ({data.bonuses.calculated.count})
        </p>
        <p>
          Approved, not paid: <strong className="tabular-nums">{formatKobo(data.bonuses.approved.kobo)}</strong> ({data.bonuses.approved.count})
        </p>
        <p>
          Paid in the period: <strong className="tabular-nums">{formatKobo(data.bonuses.paid.kobo)}</strong> ({data.bonuses.paid.count})
        </p>
        {data.bonuses.adjustments_waiting.count > 0 ? (
          <p className="text-muted-foreground">
            {data.bonuses.adjustments_waiting.count} adjustment{data.bonuses.adjustments_waiting.count === 1 ? "" : "s"} for later bonuses: {formatKobo(data.bonuses.adjustments_waiting.kobo)}
          </p>
        ) : null}
        <Link href="/admin/bonuses/" className="font-semibold text-primary">
          Bonuses
        </Link>
      </Panel>

      <Panel className="md:col-span-2 xl:col-span-4" title="Recent sensitive activity" description="Corrections, voids, reversals, refunds, staff and setting changes, newest first.">
        {data.recent_activity.length === 0 ? (
          <p className="text-[13px] text-muted-foreground">Nothing yet.</p>
        ) : (
          <ul aria-label="Recent sensitive activity" className="divide-y divide-[#f5f1f7] text-[13px]">
            {data.recent_activity.map((event) => (
              <li key={event.id} className="flex flex-col gap-0.5 py-2.5 sm:flex-row sm:justify-between sm:gap-4">
                <span>
                  <span className="font-semibold">{event.label}</span>
                  {event.detail ? <span className="text-muted-foreground">: {event.detail}</span> : null}
                  {event.reason ? <span className="text-muted-foreground">. {event.reason}</span> : null}
                </span>
                <span className="shrink-0 text-xs text-[#7a6e80]">
                  {event.actor ?? "System"} · {formatDateTime(event.at)}
                  {event.order_id ? (
                    <>
                      {" "}
                      ·{" "}
                      <Link href={links.visit(event.order_id)} className="font-semibold text-primary">
                        visit
                      </Link>
                    </>
                  ) : null}
                </span>
              </li>
            ))}
          </ul>
        )}
      </Panel>
    </div>
  );
}
