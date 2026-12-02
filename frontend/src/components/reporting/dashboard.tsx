"use client";

import Link from "next/link";
import { useState } from "react";
import { AlertTriangle, ArrowRight } from "lucide-react";
import { PeriodPicker } from "@/components/reporting/period-picker";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useDashboard } from "@/lib/api/reporting";
import type { Dashboard as DashboardData, PeriodQuery } from "@/lib/api/types";
import { formatBusinessDay, formatDateTime } from "@/lib/format";
import { formatKobo, formatKoboCompact } from "@/lib/money";

const METHOD_LABELS = { cash: "Cash", pos: "POS", transfer: "Bank transfer" } as const;

const AGE_LABELS: Record<string, string> = { "0-7": "Up to a week", "8-30": "8 to 30 days", "31-60": "31 to 60 days", "61+": "Over 60 days" };

/**
 * The owner dashboard (FR-DASH-001 to 005, 009 to 015). Billed, collected and
 * outstanding are always labelled apart (BR-050): billed is dated at the
 * bill, collected at the payment, outstanding is what is owed today.
 */
export function Dashboard() {
  const [period, setPeriod] = useState<PeriodQuery>({ period: "today" });
  const dashboard = useDashboard(period);
  const data = dashboard.data;

  return (
    <div className="space-y-6">
      <PeriodPicker value={period} onChange={setPeriod} />
      {dashboard.isError ? <Alert variant="destructive">{dashboard.error.message}</Alert> : null}
      {dashboard.isPending ? <Skeleton className="h-96 w-full" /> : null}
      {data ? <DashboardBody data={data} /> : null}
    </div>
  );
}

function periodName(data: DashboardData): string {
  const { from, to } = data.period;

  return from === to ? formatBusinessDay(from) : `${formatBusinessDay(from)} to ${formatBusinessDay(to)}`;
}

function DashboardBody({ data }: { data: DashboardData }) {
  const maxAge = Math.max(1, ...data.outstanding_by_age.map((age) => age.balance_kobo));

  return (
    <>
      <p className="text-sm text-muted-foreground">{periodName(data)}</p>

      <ul className="grid gap-3 sm:grid-cols-3" aria-label="Money">
        <StatTile label="Billed" value={data.figures.billed_kobo} note={`${data.figures.invoices} bill${data.figures.invoices === 1 ? "" : "s"}, dated at the bill`} testId="billed" />
        <StatTile label="Collected" value={data.figures.collected_kobo} note="Payments less reversals and refunds, dated at the payment" testId="collected" />
        <StatTile label="Outstanding today" value={data.figures.outstanding_kobo} note={`Owed on ${data.figures.outstanding_invoices} bill${data.figures.outstanding_invoices === 1 ? "" : "s"}, whatever the period`} testId="outstanding" />
      </ul>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card className="lg:col-span-2">
          <CardHeader className="flex flex-row items-start justify-between gap-2">
            <div className="space-y-1">
              <CardTitle className="flex items-center gap-2">
                Needs attention <Badge variant={data.attention.count > 0 ? "warning" : "success"}>{data.attention.count}</Badge>
              </CardTitle>
              <CardDescription>Things to look at: bills with an exception, changed prices, removed items, reversals, refunds, end-of-day differences and transfers not received.</CardDescription>
            </div>
            <Link href="/admin/exceptions/" className="flex shrink-0 items-center gap-1 text-sm underline-offset-4 hover:underline">
              See all <ArrowRight className="size-4" aria-hidden />
            </Link>
          </CardHeader>
          <CardContent>
            {data.attention.items.length === 0 ? (
              <p className="text-sm text-muted-foreground">Nothing waiting. Everything has been reviewed.</p>
            ) : (
              <ul className="divide-y" aria-label="Needs attention">
                {data.attention.items.map((item) => (
                  <li key={`${item.subject_type}-${item.subject_id}`} className="flex flex-col gap-0.5 py-2 text-sm sm:flex-row sm:items-baseline sm:justify-between sm:gap-4">
                    <span className="min-w-0">
                      {item.high_priority ? <Badge variant="warning" className="mr-2">High priority</Badge> : null}
                      <span className="font-medium">{item.label}</span>
                      <span className="text-muted-foreground">
                        {" "}
                        {item.item_name ? `${item.item_name}. ` : ""}
                        {item.detail}
                      </span>
                    </span>
                    <span className="shrink-0 text-xs text-muted-foreground">
                      {item.order ? (
                        <Link href={`/desk/visit/?id=${item.order.id}`} className="underline-offset-4 hover:underline">
                          {item.order.reference}
                        </Link>
                      ) : item.closing_id ? (
                        <Link href="/admin/closings/" className="underline-offset-4 hover:underline">
                          End of day
                        </Link>
                      ) : null}
                      {item.by ? ` · ${item.by}` : ""} · {formatDateTime(item.at)}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Money by method</CardTitle>
            <CardDescription>What came in and went back out in the period.</CardDescription>
          </CardHeader>
          <CardContent>
            <table className="w-full text-sm" aria-label="Money by method">
              <thead>
                <tr className="border-b text-left text-xs text-muted-foreground">
                  <th className="py-2 font-medium">Method</th>
                  <th className="py-2 text-right font-medium">Received</th>
                  <th className="py-2 text-right font-medium">Given back</th>
                  <th className="py-2 text-right font-medium">Collected</th>
                </tr>
              </thead>
              <tbody>
                {(Object.keys(METHOD_LABELS) as (keyof typeof METHOD_LABELS)[]).map((method) => {
                  const row = data.by_method[method];

                  return (
                    <tr key={method} className="border-b last:border-0">
                      <td className="py-2">{METHOD_LABELS[method]}</td>
                      <td className="py-2 text-right tabular-nums">{formatKobo(row.received_kobo)}</td>
                      <td className="py-2 text-right tabular-nums">{formatKobo(row.reversed_kobo + row.refunded_kobo)}</td>
                      <td className="py-2 text-right font-medium tabular-nums">{formatKobo(row.collected_kobo)}</td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Owed, by how long</CardTitle>
            <CardDescription>Balances on bills, counted from the day of the bill.</CardDescription>
          </CardHeader>
          <CardContent>
            <ul className="space-y-3" aria-label="Owed by age">
              {data.outstanding_by_age.map((age) => (
                <li key={age.age} className="grid grid-cols-[7.5rem_1fr_auto] items-center gap-3 text-sm" title={`${AGE_LABELS[age.age] ?? age.age}: ${formatKobo(age.balance_kobo)} on ${age.invoices} bill(s)`}>
                  <span>{AGE_LABELS[age.age] ?? age.age}</span>
                  <span className="h-2 rounded-full bg-primary/15" aria-hidden>
                    <span className="block h-2 rounded-full bg-primary" style={{ width: `${age.balance_kobo === 0 ? 0 : Math.max(2, (age.balance_kobo / maxAge) * 100)}%` }} />
                  </span>
                  <span className="text-right tabular-nums">
                    {formatKoboCompact(age.balance_kobo)} <span className="text-xs text-muted-foreground">({age.invoices})</span>
                  </span>
                </li>
              ))}
            </ul>
            <Link href="/admin/reports/?report=outstanding" className="mt-3 inline-flex items-center gap-1 text-sm underline-offset-4 hover:underline">
              Every bill with a balance <ArrowRight className="size-4" aria-hidden />
            </Link>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>End of day</CardTitle>
            <CardDescription>Closings in the period, with their differences.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-3 text-sm">
            <p>
              {data.closings.by_status.approved} approved, {data.closings.by_status.submitted} waiting for approval, {data.closings.by_status.draft} not submitted.
            </p>
            {data.closings.overdue_drafts.length > 0 ? (
              <Alert variant="warning">
                <AlertTriangle className="mr-1 inline size-4" aria-hidden />
                Not submitted: {data.closings.overdue_drafts.map((draft) => `${draft.person} (${formatBusinessDay(draft.business_day)})`).join(", ")}.
              </Alert>
            ) : null}
            {data.closings.with_discrepancy.length > 0 ? (
              <ul className="divide-y rounded-lg border" aria-label="Closings that do not match">
                {data.closings.with_discrepancy.slice(0, 6).map((closing) => (
                  <li key={closing.id} className="flex items-center justify-between gap-2 p-2">
                    <span>
                      {closing.person}, {formatBusinessDay(closing.business_day)}
                    </span>
                    <span className={closing.discrepancy_kobo < 0 ? "font-medium text-destructive tabular-nums" : "font-medium tabular-nums"}>{formatKobo(closing.discrepancy_kobo)}</span>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-muted-foreground">Every submitted closing matched.</p>
            )}
            <Link href="/admin/closings/" className="inline-flex items-center gap-1 underline-offset-4 hover:underline">
              Closings <ArrowRight className="size-4" aria-hidden />
            </Link>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Bank transfers</CardTitle>
            <CardDescription>Not confirmed after {data.transfers.alert_days} days, and not received in the period.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-3 text-sm">
            <p>
              <span className="font-semibold">{data.transfers.unverified}</span> waiting too long ({formatKobo(data.transfers.unverified_kobo)}).{" "}
              <span className="font-semibold">{data.transfers.rejected}</span> not received ({formatKobo(data.transfers.rejected_kobo)}).
            </p>
            {data.transfers.oldest.length > 0 ? (
              <ul className="divide-y rounded-lg border" aria-label="Transfers waiting too long">
                {data.transfers.oldest.map((transfer) => (
                  <li key={transfer.payment_id} className="flex items-center justify-between gap-2 p-2">
                    <span className="min-w-0">
                      {formatKobo(transfer.amount_kobo)}, {transfer.external_reference ?? "no reference"}
                      <span className="block text-xs text-muted-foreground">
                        {transfer.customer_name}, taken by {transfer.recorded_by}
                      </span>
                    </span>
                    <Badge variant="warning">{transfer.days_waiting} days</Badge>
                  </li>
                ))}
              </ul>
            ) : null}
            <Link href="/admin/transfers/" className="inline-flex items-center gap-1 underline-offset-4 hover:underline">
              Transfers <ArrowRight className="size-4" aria-hidden />
            </Link>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Visits and services</CardTitle>
            <CardDescription>Open visits now; services recorded in the period.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-3 text-sm">
            <p>
              <span className="font-semibold">{data.activity.open_visits.total}</span> open visit{data.activity.open_visits.total === 1 ? "" : "s"}: {data.activity.open_visits.today} from today,{" "}
              {data.activity.open_visits.yesterday} from yesterday, {data.activity.open_visits.older} older.
            </p>
            <p>
              <span className="font-semibold">{data.activity.performed}</span> services recorded. <span className="font-semibold">{data.activity.waiting}</span> on open visits not recorded yet.
            </p>
            {data.activity.top_services.length > 0 ? (
              <ol className="list-decimal space-y-0.5 pl-5" aria-label="Most recorded services">
                {data.activity.top_services.map((service) => (
                  <li key={service.name}>
                    {service.name} <span className="text-muted-foreground">({service.count})</span>
                  </li>
                ))}
              </ol>
            ) : null}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Discounts and tax</CardTitle>
            <CardDescription>On the bills of the period.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>
              Discounts <span className="font-semibold">{formatKobo(data.discounts_and_tax.discount_kobo)}</span> on {data.discounts_and_tax.invoices_with_discount} of {data.discounts_and_tax.invoices} bills.
            </p>
            <p>
              Tax <span className="font-semibold">{formatKobo(data.discounts_and_tax.tax_kobo)}</span>.
            </p>
            <Link href="/admin/reports/?report=discounts-tax" className="inline-flex items-center gap-1 underline-offset-4 hover:underline">
              Bill by bill <ArrowRight className="size-4" aria-hidden />
            </Link>
          </CardContent>
        </Card>

        <Card className="lg:col-span-2">
          <CardHeader>
            <CardTitle>Recent sensitive activity</CardTitle>
            <CardDescription>Corrections, voids, reversals, refunds, staff and setting changes, newest first.</CardDescription>
          </CardHeader>
          <CardContent>
            {data.recent_activity.length === 0 ? (
              <p className="text-sm text-muted-foreground">Nothing yet.</p>
            ) : (
              <ul className="divide-y text-sm" aria-label="Recent sensitive activity">
                {data.recent_activity.map((event) => (
                  <li key={event.id} className="flex flex-col gap-0.5 py-2 sm:flex-row sm:justify-between sm:gap-4">
                    <span>
                      <span className="font-medium">{event.label}</span>
                      {event.detail ? <span className="text-muted-foreground">: {event.detail}</span> : null}
                      {event.reason ? <span className="text-muted-foreground">. {event.reason}</span> : null}
                    </span>
                    <span className="shrink-0 text-xs text-muted-foreground">
                      {event.actor ?? "System"} · {formatDateTime(event.at)}
                      {event.order_id ? (
                        <>
                          {" "}
                          ·{" "}
                          <Link href={`/desk/visit/?id=${event.order_id}`} className="underline-offset-4 hover:underline">
                            visit
                          </Link>
                        </>
                      ) : null}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
      </div>
    </>
  );
}

function StatTile({ label, value, note, testId }: { label: string; value: number; note: string; testId: string }) {
  return (
    <li className="space-y-1 rounded-xl border bg-card p-4">
      <p className="text-sm text-muted-foreground">{label}</p>
      <p className="text-2xl font-semibold" data-testid={testId}>
        {formatKoboCompact(value)}
      </p>
      <p className="text-xs text-muted-foreground">{note}</p>
    </li>
  );
}
