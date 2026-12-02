"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { Download } from "lucide-react";
import { PeriodPicker } from "@/components/reporting/period-picker";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { ApiError } from "@/lib/api/errors";
import { reportCsv, saveBlob, useReport } from "@/lib/api/reporting";
import type { PeriodQuery, Report, ReportColumn, ReportName } from "@/lib/api/types";
import { formatBusinessDay } from "@/lib/format";
import { formatKobo } from "@/lib/money";

const REPORTS: { name: ReportName; label: string; about: string }[] = [
  { name: "revenue", label: "Revenue", about: "Billed and collected for each day. Billed is dated at the bill, collected at the payment." },
  { name: "payments", label: "Payments", about: "Money in and out by method: received, reversed, refunded and collected." },
  { name: "outstanding", label: "Owed", about: "Every bill with a balance today, oldest first. The period does not change this list." },
  { name: "transfers", label: "Transfer problems", about: "Transfers not confirmed after the alert period, and transfers not received in the period." },
  { name: "discounts-tax", label: "Discounts and tax", about: "Each bill of the period that had a discount or tax." },
];

/**
 * Admin › Reports (roadmap P6 task 3): the same figures as the dashboard
 * (FR-DASH-010), as tables, each downloadable as CSV for Excel.
 */
export function ReportsView() {
  const params = useSearchParams();
  const router = useRouter();
  const requested = params.get("report") as ReportName | null;
  const name: ReportName = REPORTS.some((report) => report.name === requested) ? (requested as ReportName) : "revenue";
  const [period, setPeriod] = useState<PeriodQuery>({ period: "month" });
  const report = useReport(name, period);
  const [downloading, setDownloading] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  async function download() {
    setDownloading(true);
    setFailure(null);

    try {
      const file = await reportCsv(name, period);
      saveBlob(file.blob, file.name);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "The file could not be made. Please try again.");
    } finally {
      setDownloading(false);
    }
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-2" role="tablist" aria-label="Reports">
        {REPORTS.map((item) => (
          <Button
            key={item.name}
            type="button"
            size="sm"
            role="tab"
            aria-selected={item.name === name}
            variant={item.name === name ? "default" : "outline"}
            onClick={() => router.replace(`/admin/reports/?report=${item.name}`)}
          >
            {item.label}
          </Button>
        ))}
      </div>
      <p className="text-sm text-muted-foreground">{REPORTS.find((item) => item.name === name)?.about}</p>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <PeriodPicker value={period} onChange={setPeriod} />
        <Button type="button" variant="outline" disabled={downloading || !report.data} onClick={() => void download()}>
          <Download className="size-4" aria-hidden />
          {downloading ? "Preparing..." : "Download CSV"}
        </Button>
      </div>
      {failure ? <Alert variant="destructive">{failure}</Alert> : null}
      {report.isError ? <Alert variant="destructive">{report.error.message}</Alert> : null}
      {report.isPending ? <Skeleton className="h-72 w-full" /> : null}
      {report.data ? <ReportTable report={report.data} /> : null}
    </div>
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

function ReportTable({ report }: { report: Report }) {
  if (report.rows.length === 0) {
    return <p className="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground">Nothing in this period.</p>;
  }

  const numeric = (column: ReportColumn) => column.kind === "money" || column.kind === "number";

  return (
    <div className="overflow-x-auto rounded-xl border bg-card">
      <table className="w-full min-w-[36rem] text-sm" aria-label={report.title}>
        <thead>
          <tr className="border-b text-left text-xs text-muted-foreground">
            {report.columns.map((column) => (
              <th key={column.key} className={`px-3 py-2 font-medium ${numeric(column) ? "text-right" : ""}`}>
                {column.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {report.rows.map((row, index) => (
            <tr key={index} className="border-b last:border-0">
              {report.columns.map((column, position) => {
                const text = cell(column, row[column.key]);
                const orderId = row.order_id;

                return (
                  <td key={column.key} className={`px-3 py-2 ${numeric(column) ? "text-right tabular-nums" : ""}`}>
                    {position === 0 && typeof orderId === "number" ? (
                      <Link href={`/desk/visit/?id=${orderId}`} className="underline-offset-4 hover:underline">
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
          <tr className="border-t font-medium">
            {report.columns.map((column, position) => (
              <td key={column.key} className={`px-3 py-2 ${numeric(column) ? "text-right tabular-nums" : ""}`}>
                {position === 0 ? "Total" : column.key in report.totals ? cell(column, report.totals[column.key]) : ""}
              </td>
            ))}
          </tr>
        </tfoot>
      </table>
    </div>
  );
}
