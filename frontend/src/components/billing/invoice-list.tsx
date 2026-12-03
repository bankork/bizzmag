"use client";

import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { Receipt, Search } from "lucide-react";
import { DataTable, Pager, type Column } from "@/components/shared/data-table";
import { UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Input } from "@/components/ui/input";
import { useInvoices, type InvoiceFilters } from "@/lib/api/billing";
import type { InvoiceSummary } from "@/lib/api/types";
import { formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { useAreaLinks } from "@/lib/area-links";

/**
 * Desk › Invoices: issued invoices, newest first, found by number, visit
 * reference or customer name (FR-INV-009), each with what is still owed.
 * "Not fully paid" (or a link with ?show=owed) lists only bills with money
 * owed, so the desk can chase them.
 */
export function InvoiceList() {
  const links = useAreaLinks();
  const params = useSearchParams();
  const [search, setSearch] = useState("");
  const [filters, setFilters] = useState<InvoiceFilters>({ q: "", page: 1, perPage: 25, owed: params.get("show") === "owed" });
  const invoices = useInvoices(filters);
  const pagination = invoices.data?.pagination;

  // Search as you type, a moment after the last key.
  useEffect(() => {
    const timer = setTimeout(() => setFilters((current) => (current.q === search.trim() ? current : { ...current, q: search.trim(), page: 1 })), 300);

    return () => clearTimeout(timer);
  }, [search]);

  const columns: Column<InvoiceSummary>[] = [
    {
      key: "number",
      header: "Invoice",
      cell: (invoice) => (
        <span className="block">
          <span className="block tabular-nums">{invoice.number}</span>
          <span className="block text-xs font-normal text-muted-foreground">{formatDateTime(invoice.finalised_at)}</span>
        </span>
      ),
    },
    {
      key: "customer",
      header: "Customer",
      cell: (invoice) => (
        <span className="block">
          <span className="block font-semibold">{invoice.order.customer_name}</span>
          <span className="block text-xs text-muted-foreground tabular-nums">{invoice.order.reference}</span>
        </span>
      ),
    },
    { key: "total", header: "Total", align: "right", cell: (invoice) => <span className="font-semibold">{formatKobo(invoice.total_kobo)}</span> },
    { key: "paid", header: "Paid so far", align: "right", hideBelow: "md", cell: (invoice) => <span className="text-muted-foreground">{invoice.paid_kobo !== undefined ? formatKobo(invoice.paid_kobo) : ""}</span> },
    { key: "status", header: "Status", align: "right", cell: (invoice) => <PaymentState invoice={invoice} /> },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <UnderlineTabs label="Show">
          <UnderlineTab active={!filters.owed} count={!filters.owed ? pagination?.total : undefined} onClick={() => setFilters((current) => ({ ...current, owed: false, page: 1 }))}>
            All invoices
          </UnderlineTab>
          <UnderlineTab active={Boolean(filters.owed)} count={filters.owed ? pagination?.total : undefined} onClick={() => setFilters((current) => ({ ...current, owed: true, page: 1 }))}>
            Not fully paid
          </UnderlineTab>
        </UnderlineTabs>
        <form
          role="search"
          className="relative w-full sm:w-80"
          onSubmit={(event) => {
            event.preventDefault();
            setFilters((current) => ({ ...current, q: search.trim(), page: 1 }));
          }}
        >
          <Search className="pointer-events-none absolute top-3.5 left-3.5 size-[17px] text-muted-foreground" aria-hidden />
          <label htmlFor="invoice-search" className="sr-only">
            Search invoices
          </label>
          <Input id="invoice-search" placeholder="Invoice number, visit or name" value={search} onChange={(event) => setSearch(event.target.value)} className="pl-10" />
        </form>
      </div>

      {invoices.isError ? <Alert variant="destructive">{invoices.error.message}</Alert> : null}
      {filters.owed && pagination ? <p className="text-sm text-muted-foreground">{pagination.total} {pagination.total === 1 ? "bill" : "bills"} with money owed.</p> : null}

      <DataTable
        label="Invoices"
        columns={columns}
        rows={invoices.data?.invoices}
        rowKey={(invoice) => invoice.id}
        rowHref={(invoice) => links.invoice(invoice.id)}
        loading={invoices.isPending || invoices.isPlaceholderData}
        empty={{ icon: Receipt, title: filters.q ? "No invoice matches this search" : filters.owed ? "Every bill is fully paid" : "No invoices yet" }}
        footer={
          <Pager
            pagination={pagination}
            onPage={(page) => setFilters((current) => ({ ...current, page }))}
            onPageSize={(perPage) => setFilters((current) => ({ ...current, perPage, page: 1 }))}
            noun="invoice"
          />
        }
      />
    </div>
  );
}

/** Paid, part paid with the amount owed, unpaid, or voided (FR-PAY-012). */
function PaymentState({ invoice }: { invoice: InvoiceSummary }) {
  switch (invoice.payment_status) {
    case "paid":
      return <Badge variant="success">Paid</Badge>;
    case "partially_paid":
      return <Badge variant="warning">{formatKobo(invoice.balance_kobo ?? 0)} owed</Badge>;
    case "unpaid":
      return <Badge variant="danger">Unpaid</Badge>;
    case "voided":
      return <Badge variant="muted">Voided</Badge>;
    default:
      return null;
  }
}
