"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import {
  AlertTriangle,
  CheckCircle2,
  Clock,
  Download,
  Receipt,
  Search,
} from "lucide-react";
import { cn } from "cn";
import { downloadText } from "@/components/customers/customer-format";
import { Pager } from "@/components/shared/data-table";
import {
  EmptyState,
  FigureCard,
  Segmented,
  SegmentedButton,
  UnderlineTab,
  UnderlineTabs,
} from "@/components/shared/kit";
import { useToast } from "@/components/shared/toast";
import { Alert } from "@/components/ui/alert";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Skeleton } from "@/components/ui/skeleton";
import {
  useInvoices,
  type InvoiceFilters,
  type InvoicePayment,
} from "@/lib/api/billing";
import type { InvoiceSummary } from "@/lib/api/types";
import { useAreaLinks } from "@/lib/area-links";
import { formatBusinessDay } from "@/lib/format";
import { formatKobo } from "@/lib/money";

const PERIODS: { key: NonNullable<InvoiceFilters["period"]>; label: string }[] =
  [
    { key: "today", label: "Today" },
    { key: "week", label: "This week" },
    { key: "month", label: "This month" },
    { key: "all", label: "All time" },
  ];

const TABS: { key: InvoicePayment; label: string }[] = [
  { key: "all", label: "All" },
  { key: "owed", label: "Not fully paid" },
  { key: "unpaid", label: "Unpaid" },
  { key: "part_paid", label: "Part paid" },
  { key: "paid", label: "Paid" },
  { key: "refunded", label: "Refunded" },
];

const PERIOD_NOTE: Record<NonNullable<InvoiceFilters["period"]>, string> = {
  today: "today",
  week: "this week",
  month: "this month",
  all: "in all",
};

/**
 * Invoices (FR-INV-009, FR-PAY-012, the bizzmag design): every finalised
 * bill by period, with what was paid and what is owed. Tabs by payment
 * state (?show=owed opens "Not fully paid"), search by number, visit or
 * name, and how it was paid.
 */
export function InvoiceList() {
  const links = useAreaLinks();
  const toast = useToast();
  const params = useSearchParams();
  const [search, setSearch] = useState("");
  const [filters, setFilters] = useState<InvoiceFilters>({
    q: "",
    page: 1,
    perPage: 25,
    payment: params.get("show") === "owed" ? "owed" : "all",
    period: "all",
    method: "any",
  });
  const invoices = useInvoices(filters);
  const counts = invoices.data?.counts;
  const summary = invoices.data?.summary;
  const rows = invoices.data?.invoices;
  const period = filters.period ?? "all";
  // The sums under the table are of the rows on screen, voided bills left out.
  const live = (rows ?? []).filter((invoice) => invoice.status !== "voided");
  const pageTotals = {
    total: live.reduce((sum, invoice) => sum + invoice.total_kobo, 0),
    paid: live.reduce((sum, invoice) => sum + (invoice.paid_kobo ?? 0), 0),
    owed: live.reduce((sum, invoice) => sum + (invoice.balance_kobo ?? 0), 0),
  };

  // Search as you type, a moment after the last key.
  useEffect(() => {
    const timer = setTimeout(
      () =>
        setFilters((current) =>
          current.q === search.trim()
            ? current
            : { ...current, q: search.trim(), page: 1 },
        ),
      300,
    );

    return () => clearTimeout(timer);
  }, [search]);

  const tabCount = (key: InvoicePayment) =>
    counts
      ? key === "owed"
        ? counts.unpaid + counts.part_paid
        : counts[key]
      : undefined;
  const exportCsv = () => {
    if (!rows) {
      return;
    }

    const cell = (text: string) =>
      /[",\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
    const csv = [
      [
        "Invoice",
        "Customer",
        "Visit",
        "Day",
        "Items",
        "Total",
        "Paid",
        "Balance",
        "Status",
      ],
      ...rows.map((invoice) => [
        invoice.number_printed,
        invoice.order.customer_name,
        invoice.order.reference,
        invoice.business_day ?? "",
        (invoice.items ?? []).join(", "),
        formatKobo(invoice.total_kobo),
        formatKobo(invoice.paid_kobo ?? 0),
        formatKobo(invoice.balance_kobo ?? 0),
        statusOf(invoice).label,
      ]),
    ]
      .map((row) =>
        row
          .map((value) => cell(/^[=+\-@]/.test(value) ? `'${value}` : value))
          .join(","),
      )
      .join("\n");
    downloadText(`invoices-${new Date().toISOString().slice(0, 10)}.csv`, csv);
    toast(
      `${rows.length} ${rows.length === 1 ? "invoice" : "invoices"} downloaded`,
    );
  };

  return (
    <div className="flex flex-col gap-[22px]">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="min-w-0">
          <h1 className="font-heading text-2xl font-extrabold tracking-[-0.02em] sm:text-[30px]">
            Invoices
          </h1>
          <p className="mt-1 text-muted-foreground">
            Every finalised bill. Billed is dated at the bill, paid at the
            payment.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2.5">
          <Segmented label="Period">
            {PERIODS.map((option) => (
              <SegmentedButton
                key={option.key}
                active={period === option.key}
                onClick={() =>
                  setFilters((current) => ({
                    ...current,
                    period: option.key,
                    page: 1,
                  }))
                }
              >
                {option.label}
              </SegmentedButton>
            ))}
          </Segmented>
          <button
            type="button"
            onClick={exportCsv}
            disabled={!rows || rows.length === 0}
            className="flex h-[42px] items-center gap-2 rounded-xl border border-input bg-card px-3.5 text-sm font-semibold text-[#3f1c60] hover:bg-muted disabled:opacity-50"
          >
            <Download className="size-4" aria-hidden />
            Export
          </button>
        </div>
      </div>

      {summary ? (
        <ul
          aria-label="Invoice figures"
          className="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-4"
        >
          <FigureCard
            icon={Receipt}
            label="Billed"
            value={formatKobo(summary.billed_kobo)}
            note={`${summary.invoices} ${summary.invoices === 1 ? "invoice" : "invoices"} ${PERIOD_NOTE[period]}`}
          />
          <FigureCard
            icon={CheckCircle2}
            label="Paid"
            value={formatKobo(summary.paid_kobo)}
            note={`${Math.round((summary.paid_kobo / Math.max(1, summary.billed_kobo)) * 100)}% of what was billed`}
          />
          <FigureCard
            icon={Clock}
            label="Owed today"
            value={formatKobo(summary.owed_kobo)}
            note="On every open invoice, any period"
            dark
          />
          <FigureCard
            icon={AlertTriangle}
            label="Over two weeks old"
            value={summary.overdue.invoices}
            note={`${formatKobo(summary.overdue.balance_kobo)} to chase`}
            warn={summary.overdue.invoices > 0}
          />
        </ul>
      ) : (
        <Skeleton className="h-[120px] rounded-[18px]" />
      )}

      <section
        aria-label="Invoice list"
        className="rounded-[18px] border bg-card"
      >
        <div className="px-5">
          <UnderlineTabs label="Show">
            {TABS.map((tab) => (
              <UnderlineTab
                key={tab.key}
                active={filters.payment === tab.key}
                count={tabCount(tab.key)}
                onClick={() =>
                  setFilters((current) => ({
                    ...current,
                    payment: tab.key,
                    page: 1,
                  }))
                }
              >
                {tab.label}
              </UnderlineTab>
            ))}
          </UnderlineTabs>
        </div>

        <div className="flex flex-wrap items-center gap-2.5 px-5 py-4">
          <div role="search" className="relative min-w-[220px] flex-1">
            <Search
              className="pointer-events-none absolute top-3 left-3.5 size-[17px] text-muted-foreground"
              aria-hidden
            />
            <label htmlFor="invoice-search" className="sr-only">
              Search invoices
            </label>
            <Input
              id="invoice-search"
              placeholder="Invoice number, visit or customer"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
              className="h-[42px] pl-10"
            />
          </div>
          <div className="flex items-center gap-2">
            <label
              htmlFor="invoice-method"
              className="text-[13px] text-muted-foreground"
            >
              Paid by
            </label>
            <NativeSelect
              id="invoice-method"
              value={filters.method}
              onChange={(event) =>
                setFilters((current) => ({
                  ...current,
                  method: event.target.value as InvoiceFilters["method"],
                  page: 1,
                }))
              }
              className="h-[42px] w-auto"
            >
              <option value="any">Any method</option>
              <option value="cash">Cash</option>
              <option value="pos">POS</option>
              <option value="transfer">Bank transfer</option>
            </NativeSelect>
          </div>
        </div>

        {filters.payment === "owed" && invoices.data?.pagination ? (
          <p className="px-5 pb-3 text-sm text-muted-foreground">
            {invoices.data.pagination.total}{" "}
            {invoices.data.pagination.total === 1 ? "bill" : "bills"} with money
            owed.
          </p>
        ) : null}

        {invoices.isError ? (
          <Alert variant="destructive" className="mx-5 mb-4">
            {invoices.error.message}
          </Alert>
        ) : null}

        {rows && rows.length === 0 ? (
          <div className="px-5 pb-5">
            <EmptyState
              icon={Receipt}
              title={
                filters.payment === "owed"
                  ? "Every bill is fully paid"
                  : "No invoice matches"
              }
            >
              Try a different period or clear the search.
            </EmptyState>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table
              aria-label="Invoices"
              aria-busy={invoices.isPending || invoices.isPlaceholderData}
              className="w-full min-w-[1040px] text-sm"
            >
              <thead>
                <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
                  <th scope="col" className="w-[160px] py-3 pr-3 pl-5">
                    Invoice
                  </th>
                  <th scope="col" className="p-3">
                    Customer
                  </th>
                  <th scope="col" className="w-[130px] p-3">
                    Date
                  </th>
                  <th scope="col" className="p-3">
                    Items
                  </th>
                  <th scope="col" className="w-[120px] p-3 text-right">
                    Total
                  </th>
                  <th scope="col" className="w-[120px] p-3 text-right">
                    Paid
                  </th>
                  <th scope="col" className="w-[120px] p-3 text-right">
                    Balance
                  </th>
                  <th scope="col" className="w-[130px] py-3 pr-5 pl-3">
                    Status
                  </th>
                </tr>
              </thead>
              <tbody>
                {!rows
                  ? Array.from({ length: 6 }, (_, index) => (
                      <tr key={index} className="border-t border-[#f3eff6]">
                        <td colSpan={8} className="px-5 py-3">
                          <Skeleton className="h-[34px] rounded-[10px]" />
                        </td>
                      </tr>
                    ))
                  : rows.map((invoice) => {
                      const status = statusOf(invoice);
                      const balance = invoice.balance_kobo ?? 0;

                      return (
                        <tr
                          key={invoice.id}
                          className={cn(
                            "border-t border-[#f3eff6] hover:bg-[#fbf8fd]",
                            invoice.status === "voided" && "opacity-70",
                          )}
                        >
                          <td className="py-3.5 pr-3 pl-5">
                            <Link
                              href={links.invoice(invoice.id)}
                              className="font-bold whitespace-nowrap text-[#3f1c60] tabular-nums hover:underline"
                            >
                              {invoice.number_printed}
                            </Link>
                          </td>
                          <td className="min-w-[170px] p-3">
                            <span className="block font-medium">
                              {invoice.order.customer_name}
                            </span>
                            <span className="block text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                              {invoice.order.reference}
                            </span>
                          </td>
                          <td className="p-3 whitespace-nowrap text-[#3d3342]">
                            {invoice.business_day
                              ? formatBusinessDay(invoice.business_day)
                              : ""}
                          </td>
                          <td
                            className="max-w-[260px] truncate p-3 text-[#3d3342]"
                            title={(invoice.items ?? []).join(", ")}
                          >
                            {(invoice.items ?? []).join(", ")}
                          </td>
                          <td className="p-3 text-right font-semibold tabular-nums">
                            {formatKobo(invoice.total_kobo)}
                          </td>
                          <td className="p-3 text-right text-success tabular-nums">
                            {formatKobo(invoice.paid_kobo ?? 0)}
                          </td>
                          <td
                            className={cn(
                              "p-3 text-right tabular-nums",
                              balance > 0
                                ? "font-bold text-[#8f5300]"
                                : "text-[#7a6e80]",
                            )}
                          >
                            {formatKobo(balance)}
                          </td>
                          <td className="py-3.5 pr-5 pl-3">
                            <span
                              className={cn(
                                "rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap",
                                status.className,
                              )}
                            >
                              {status.label}
                            </span>
                          </td>
                        </tr>
                      );
                    })}
              </tbody>
            </table>
          </div>
        )}

        {rows && rows.length > 0 ? (
          <div className="flex flex-wrap gap-6 border-t bg-[#fcfbfd] px-5 py-3 text-[13px] text-muted-foreground" data-testid="invoice-page-totals">
            <span>
              {rows.length === 1 ? "This invoice" : `These ${rows.length} invoices`}: <strong className="text-foreground tabular-nums">{formatKobo(pageTotals.total)}</strong> billed
            </span>
            <span>
              <strong className="text-success tabular-nums">{formatKobo(pageTotals.paid)}</strong> paid
            </span>
            <span>
              <strong className="text-[#8f5300] tabular-nums">{formatKobo(pageTotals.owed)}</strong> owed
            </span>
          </div>
        ) : null}

        <div className="border-t px-5 py-3.5">
          <Pager
            pagination={invoices.data?.pagination}
            onPage={(page) => setFilters((current) => ({ ...current, page }))}
            onPageSize={(perPage) =>
              setFilters((current) => ({ ...current, perPage, page: 1 }))
            }
            noun="invoice"
          />
        </div>
      </section>
    </div>
  );
}

/** Paid, part paid, unpaid or voided (FR-PAY-012). */
function statusOf(invoice: InvoiceSummary): {
  label: string;
  className: string;
} {
  switch (invoice.payment_status) {
    case "paid":
      return { label: "Paid", className: "bg-success-soft text-success" };
    case "partially_paid":
      return {
        label: `${formatKobo(invoice.balance_kobo ?? 0)} owed`,
        className: "bg-warning-soft text-[#8f5300]",
      };
    case "unpaid":
      return { label: "Unpaid", className: "bg-danger-soft text-[#a1202a]" };
    default:
      return { label: "Voided", className: "bg-[#f1eff2] text-[#5a4e60]" };
  }
}
