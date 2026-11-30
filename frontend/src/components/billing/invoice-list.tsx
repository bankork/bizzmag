"use client";

import Link from "next/link";
import { useState } from "react";
import { Search } from "lucide-react";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { useInvoices, type InvoiceFilters } from "@/lib/api/billing";
import { formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";

/**
 * Desk › Invoices: issued invoices, newest first, found by number, visit
 * reference or customer name (FR-INV-009).
 */
export function InvoiceList() {
  const [search, setSearch] = useState("");
  const [filters, setFilters] = useState<InvoiceFilters>({ q: "", page: 1 });
  const invoices = useInvoices(filters);
  const pagination = invoices.data?.pagination;

  return (
    <div className="space-y-4">
      <form
        role="search"
        className="flex gap-2"
        onSubmit={(event) => {
          event.preventDefault();
          setFilters({ q: search.trim(), page: 1 });
        }}
      >
        <label htmlFor="invoice-search" className="sr-only">
          Search invoices
        </label>
        <Input id="invoice-search" placeholder="Invoice number, visit or name" value={search} onChange={(event) => setSearch(event.target.value)} className="sm:max-w-xs" />
        <Button type="submit" variant="outline" aria-label="Search">
          <Search aria-hidden />
        </Button>
      </form>

      {invoices.isError ? <Alert variant="destructive">{invoices.error.message}</Alert> : null}
      {invoices.isPending ? <Skeleton className="h-64 w-full" /> : null}

      {invoices.data ? (
        invoices.data.invoices.length === 0 ? (
          <p className="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground">{filters.q ? "No invoice matches this search." : "No invoices yet."}</p>
        ) : (
          <ul className="divide-y rounded-xl border bg-card" aria-label="Invoices">
            {invoices.data.invoices.map((invoice) => (
              <li key={invoice.id}>
                <Link href={`/desk/invoice/?id=${invoice.id}`} className="flex items-center justify-between gap-3 p-3 hover:bg-muted/50">
                  <span className="min-w-0">
                    <span className="block font-medium tabular-nums">{invoice.number}</span>
                    <span className="block truncate text-sm text-muted-foreground">
                      {invoice.order.customer_name} · {invoice.order.reference} · {formatDateTime(invoice.finalised_at)}
                    </span>
                  </span>
                  <span className="font-medium tabular-nums">{formatKobo(invoice.total_kobo)}</span>
                </Link>
              </li>
            ))}
          </ul>
        )
      ) : null}

      {pagination && pagination.last_page > 1 ? (
        <div className="flex items-center justify-between text-sm">
          <Button variant="outline" disabled={pagination.page <= 1} onClick={() => setFilters((current) => ({ ...current, page: (current.page ?? 1) - 1 }))}>
            Newer
          </Button>
          <span className="text-muted-foreground">
            Page {pagination.page} of {pagination.last_page}
          </span>
          <Button variant="outline" disabled={pagination.page >= pagination.last_page} onClick={() => setFilters((current) => ({ ...current, page: (current.page ?? 1) + 1 }))}>
            Older
          </Button>
        </div>
      ) : null}
    </div>
  );
}
