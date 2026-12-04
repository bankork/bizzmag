"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { ArrowLeftRight, ChartColumn, Clock, Download, Percent, Wallet, type LucideIcon } from "lucide-react";
import { cn } from "cn";
import { PeriodPicker } from "@/components/reporting/period-picker";
import { Pager, PAGE_SIZES } from "@/components/shared/data-table";
import { StatCard, StatGrid } from "@/components/shared/kit";
import { useToast } from "@/components/shared/toast";
import { Alert } from "@/components/ui/alert";
import { Skeleton } from "@/components/ui/skeleton";
import { ApiError } from "@/lib/api/errors";
import { reportCsv, saveBlob, useReport } from "@/lib/api/reporting";
import type { PeriodQuery, Report, ReportColumn, ReportName } from "@/lib/api/types";
import { useAreaLinks } from "@/lib/area-links";
import { formatBusinessDay } from "@/lib/format";
import { formatKobo } from "@/lib/money";

type Series = { label: string; colour: string };

type Chart = { title: string; series: Series[]; bars: { label: string; values: number[] }[] };

const PLUM = "#5B2A86";
const GOLD = "#D4AF5A";

const REPORTS: { name: ReportName; label: string; note: string; icon: LucideIcon; about: string }[] = [
  { name: "revenue", label: "Sales by day", note: "Billed and collected", icon: ChartColumn, about: "Billed and collected for each day. Billed is dated at the bill, collected at the payment." },
  { name: "payments", label: "Payment methods", note: "Cash, POS, transfer", icon: Wallet, about: "Money in and out by method: received, reversed, refunded and collected." },
  { name: "outstanding", label: "Owed by age", note: "Who owes, how long", icon: Clock, about: "Every bill with a balance today, oldest first. The period does not change this list." },
  { name: "transfers", label: "Transfer problems", note: "Not confirmed or not received", icon: ArrowLeftRight, about: "Transfers not confirmed after the alert period, and transfers not received in the period." },
  { name: "discounts-tax", label: "Discounts and tax", note: "Money given away and tax", icon: Percent, about: "Each bill of the period that had a discount or tax." },
];

/**
 * Admin › Reports (roadmap P6 task 3, the bizzmag design): pick a report
 * and a period. The same figures as the dashboard (FR-DASH-010), with the
 * headline numbers, a chart where the report has a natural series, and
 * the full table, page by page, downloadable as CSV for Excel.
 */
export function ReportsView() {
  const params = useSearchParams();
  const router = useRouter();
  const toast = useToast();
  const requested = params.get("report") as ReportName | null;
  const name: ReportName = REPORTS.some((report) => report.name === requested) ? (requested as ReportName) : "revenue";
  const [period, setPeriod] = useState<PeriodQuery>({ period: "month" });
  const report = useReport(name, period);
  const [downloading, setDownloading] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const about = REPORTS.find((item) => item.name === name);

  async function download() {
    setDownloading(true);
    setFailure(null);

    try {
      const file = await reportCsv(name, period);
      saveBlob(file.blob, file.name);
      toast("CSV downloaded");
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "The file could not be made. Please try again.");
    } finally {
      setDownloading(false);
    }
  }

  return (
    <div className="flex flex-col gap-[22px]">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <PeriodPicker value={period} onChange={setPeriod} />
        <button
          type="button"
          aria-label="Download CSV"
          disabled={downloading || !report.data}
          onClick={() => void download()}
          className="inline-flex h-[42px] items-center gap-2 rounded-xl border border-[#e4dcea] bg-card px-3.5 font-semibold text-[#3f1c60] hover:bg-muted disabled:opacity-60"
        >
          <Download className="size-4" aria-hidden />
          {downloading ? "Preparing..." : "CSV"}
        </button>
      </div>

      <div role="group" aria-label="Report" className="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3">
        {REPORTS.map((item) => {
          const on = item.name === name;
          const Icon = item.icon;

          return (
            <button
              key={item.name}
              type="button"
              aria-pressed={on}
              onClick={() => router.replace(`/admin/reports/?report=${item.name}`)}
              className={cn(
                "flex flex-col items-start gap-1.5 rounded-2xl p-4 text-left transition-[transform,box-shadow] hover:-translate-y-0.5",
                on ? "border-2 border-primary bg-[#faf6fd] shadow-[0_12px_24px_-18px_rgba(91,42,134,0.6)]" : "border bg-card",
              )}
            >
              <span className={cn("mb-1 flex size-9 items-center justify-center rounded-xl", on ? "bg-primary text-white" : "bg-[#f3eef7] text-primary")}>
                <Icon className="size-[18px]" aria-hidden />
              </span>
              <span className="font-bold">{item.label}</span>
              <span className="text-xs text-muted-foreground">{item.note}</span>
            </button>
          );
        })}
      </div>

      <p className="-mt-2 text-sm text-muted-foreground">{about?.about}</p>
      {failure ? <Alert variant="destructive">{failure}</Alert> : null}
      {report.isError ? <Alert variant="destructive">{report.error.message}</Alert> : null}

      {report.isPending ? (
        <>
          <div className="grid grid-cols-3 gap-4">
            <Skeleton className="h-28 rounded-[18px]" />
            <Skeleton className="h-28 rounded-[18px]" />
            <Skeleton className="h-28 rounded-[18px]" />
          </div>
          <Skeleton className="h-72 rounded-[18px]" />
        </>
      ) : null}

      {report.data ? (
        <>
          <Figures report={report.data} />
          <ReportChart report={report.data} loading={report.isFetching && report.isPlaceholderData} />
          <ReportTable key={`${name}-${JSON.stringify(period)}`} report={report.data} />
        </>
      ) : null}
    </div>
  );
}

function Figures({ report }: { report: Report }) {
  const total = (key: string) => Number(report.totals[key] ?? 0);
  const sum = (key: string) => report.rows.reduce((acc, row) => acc + Number(row[key] ?? 0), 0);
  const count = report.rows.length;

  const cards: { label: string; value: string; note: string }[] = (() => {
    switch (report.name) {
      case "revenue":
        return [
          { label: "Billed", value: formatKobo(total("billed_kobo")), note: `${total("invoices")} ${total("invoices") === 1 ? "bill" : "bills"}, dated at the bill` },
          { label: "Collected", value: formatKobo(total("collected_kobo")), note: "Payments less refunds, dated at the payment" },
          { label: "Billed, not collected", value: formatKobo(Math.max(0, total("billed_kobo") - total("collected_kobo"))), note: "In this period" },
        ];
      case "payments":
        return [
          { label: "Collected", value: formatKobo(total("collected_kobo")), note: `${total("payments")} payments` },
          { label: "Received", value: formatKobo(total("received_kobo")), note: "Before anything given back" },
          { label: "Given back", value: formatKobo(total("reversed_kobo") + total("refunded_kobo")), note: "Reversals and refunds" },
        ];
      case "outstanding":
        return [
          { label: "Owed", value: formatKobo(total("balance_kobo") || sum("balance_kobo")), note: `${count} ${count === 1 ? "bill" : "bills"} with a balance` },
          { label: "Billed on those", value: formatKobo(total("total_kobo") || sum("total_kobo")), note: "Their totals" },
          { label: "Oldest", value: `${Math.max(0, ...report.rows.map((row) => Number(row.age_days ?? 0)))} days`, note: "Since the bill" },
        ];
      case "transfers":
        return [
          { label: "Problems", value: String(count), note: "Not confirmed or not received" },
          { label: "Money involved", value: formatKobo(total("amount_kobo") || sum("amount_kobo")), note: "Across these transfers" },
          { label: "Not received", value: String(report.rows.filter((row) => String(row.kind ?? "").toLowerCase().includes("not received")).length), note: "Back to owing" },
        ];
      default:
        return [
          { label: "Discounts", value: formatKobo(total("discount_kobo") || sum("discount_kobo")), note: `${count} ${count === 1 ? "bill" : "bills"}` },
          { label: "Tax", value: formatKobo(total("tax_kobo") || sum("tax_kobo")), note: "Collected for the government" },
          { label: "Billed on those", value: formatKobo(total("total_kobo") || sum("total_kobo")), note: "After discounts and tax" },
        ];
    }
  })();

  return (
    <StatGrid label="Figures">
      {cards.map((card, index) => (
        <StatCard key={card.label} label={card.label} value={card.value} note={card.note} featured={index === 0} />
      ))}
    </StatGrid>
  );
}

function chartOf(report: Report): Chart | null {
  const value = (row: Record<string, string | number | null>, key: string) => Number(row[key] ?? 0);

  if (report.name === "revenue") {
    return {
      title: "Billed and collected per day",
      series: [
        { label: "Billed", colour: PLUM },
        { label: "Collected", colour: GOLD },
      ],
      bars: [...report.rows]
        .sort((a, b) => String(a.day).localeCompare(String(b.day)))
        .slice(-31)
        .map((row) => ({ label: shortDay(String(row.day)), values: [value(row, "billed_kobo"), value(row, "collected_kobo")] })),
    };
  }

  if (report.name === "payments") {
    return {
      title: "Collected by method",
      series: [
        { label: "Received", colour: PLUM },
        { label: "Given back", colour: GOLD },
      ],
      bars: report.rows.map((row) => ({ label: String(row.method), values: [value(row, "received_kobo"), value(row, "reversed_kobo") + value(row, "refunded_kobo")] })),
    };
  }

  if (report.name === "outstanding") {
    const buckets = [
      { label: "Up to a week", test: (days: number) => days <= 7 },
      { label: "8 to 30 days", test: (days: number) => days > 7 && days <= 30 },
      { label: "31 to 60 days", test: (days: number) => days > 30 && days <= 60 },
      { label: "Over 60 days", test: (days: number) => days > 60 },
    ];

    return {
      title: "Balances by how long they have been owed",
      series: [{ label: "Owed", colour: "#C2410C" }],
      bars: buckets.map((bucket) => ({ label: bucket.label, values: [report.rows.filter((row) => bucket.test(value(row, "age_days"))).reduce((sum, row) => sum + value(row, "balance_kobo"), 0)] })),
    };
  }

  return null;
}

function ReportChart({ report, loading }: { report: Report; loading: boolean }) {
  const chart = chartOf(report);

  if (!chart || chart.bars.length === 0) {
    return null;
  }

  const highest = Math.max(1, ...chart.bars.flatMap((bar) => bar.values));

  return (
    <section aria-labelledby="chart-title" className="flex flex-col gap-3.5 rounded-[18px] border bg-card p-5">
      <div className="flex flex-wrap items-center justify-between gap-2.5">
        <h2 id="chart-title" className="font-heading text-[17px] font-bold">
          {chart.title}
        </h2>
        {chart.series.length > 1 ? (
          <div className="flex gap-4 text-[13px]">
            {chart.series.map((series) => (
              <span key={series.label} className="flex items-center gap-1.5">
                <span aria-hidden className="size-2.5 rounded-[3px]" style={{ background: series.colour }} />
                {series.label}
              </span>
            ))}
          </div>
        ) : null}
      </div>
      {loading ? (
        <Skeleton className="h-[220px]" />
      ) : (
        <div role="img" aria-label={`${chart.title}. The table below has every figure.`} className="flex h-[220px] items-end gap-2 overflow-x-auto">
          {chart.bars.map((bar) => (
            <div key={bar.label} title={`${bar.label}: ${bar.values.map((amount, index) => `${chart.series[index].label} ${formatKobo(amount)}`).join(", ")}`} className="group flex h-full min-w-7 flex-1 flex-col items-center justify-end gap-1.5">
              <div className="flex h-[180px] w-full items-end justify-center gap-[3px]">
                {bar.values.map((amount, index) => (
                  <span
                    key={chart.series[index].label}
                    className="block w-full max-w-7 rounded-t-[4px] transition-opacity group-hover:opacity-80"
                    style={{ height: `${Math.max(amount > 0 ? 2 : 0, Math.round((amount / highest) * 180))}px`, background: chart.series[index].colour }}
                  />
                ))}
              </div>
              <span className="text-[11px] whitespace-nowrap text-muted-foreground">{bar.label}</span>
            </div>
          ))}
        </div>
      )}
    </section>
  );
}

function cell(column: ReportColumn, value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === "") {
    return "";
  }

  if (column.kind === "money") {
    return formatKobo(Number(value));
  }

  if (column.kind === "date") {
    return formatBusinessDay(String(value));
  }

  return String(value);
}

/** Every row of the report, a page at a time; the totals always cover the whole report. */
function ReportTable({ report }: { report: Report }) {
  const links = useAreaLinks();
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState<number>(PAGE_SIZES[1]);

  if (report.rows.length === 0) {
    return <p className="rounded-[18px] border bg-card p-8 text-center text-sm text-muted-foreground">Nothing in this period.</p>;
  }

  const numeric = (column: ReportColumn) => column.kind === "money" || column.kind === "number";
  const last = Math.max(1, Math.ceil(report.rows.length / perPage));
  const current = Math.min(page, last);
  const rows = report.rows.slice((current - 1) * perPage, current * perPage);

  return (
    <section aria-label="Table" className="overflow-hidden rounded-[18px] border bg-card">
      <div className="overflow-x-auto">
        <table className="w-full min-w-[36rem] text-sm" aria-label={report.title}>
          <thead>
            <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
              {report.columns.map((column) => (
                <th key={column.key} className={cn("px-4 py-3 font-semibold whitespace-nowrap", numeric(column) && "text-right")}>
                  {column.label}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {rows.map((row, index) => (
              <tr key={index} className="border-t border-[#f3eff6] hover:bg-[#fbf8fd]">
                {report.columns.map((column, position) => {
                  const text = cell(column, row[column.key]);
                  const orderId = row.order_id;

                  return (
                    <td key={column.key} className={cn("px-4 py-3", numeric(column) && "text-right tabular-nums", column.key === "balance_kobo" && Number(row[column.key]) > 0 && "font-bold text-warning")}>
                      {position === 0 && typeof orderId === "number" ? (
                        <Link href={links.visit(orderId)} className="font-semibold text-primary hover:underline">
                          {text}
                        </Link>
                      ) : (
                        text
                      )}
                    </td>
                  );
                })}
              </tr>
            ))}
          </tbody>
          <tfoot>
            <tr className="border-t border-[#ece6f0] bg-[#faf8fc] font-extrabold">
              {report.columns.map((column, position) => (
                <td key={column.key} className={cn("px-4 py-3", numeric(column) && "text-right tabular-nums")}>
                  {position === 0 ? (last > 1 ? "Total, this page" : "Total") : column.key in report.totals ? cell(column, rows.reduce((sum, row) => sum + Number(row[column.key] ?? 0), 0)) : ""}
                </td>
              ))}
            </tr>
          </tfoot>
        </table>
      </div>
      <div className="border-t px-4 py-3">
        <Pager
          pagination={{ page: current, per_page: perPage, total: report.rows.length, last_page: last }}
          onPage={setPage}
          onPageSize={(size) => {
            setPerPage(size);
            setPage(1);
          }}
          noun="row"
        />
      </div>
    </section>
  );
}

/** "2026-11-30" -> "30 Nov". */
function shortDay(day: string): string {
  const [year, month, date] = day.split("-").map(Number);

  return new Intl.DateTimeFormat("en-NG", { day: "numeric", month: "short", timeZone: "UTC" }).format(new Date(Date.UTC(year, month - 1, date)));
}
