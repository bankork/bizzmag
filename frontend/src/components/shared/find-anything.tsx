"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Receipt, Scissors, Search, UserRound, type LucideIcon } from "lucide-react";
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { apiFetch } from "@/lib/api/client";
import type { Customer, InvoiceSummary, Order } from "@/lib/api/types";
import { useArea, useAreaLinks } from "@/lib/area-links";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatKobo } from "@/lib/money";

const LIMIT = 5;

type Results = { visits: Order[]; invoices: InvoiceSummary[]; customers: Customer[] };

/**
 * Find a visit (V-...), an invoice (INV-...) or a customer (name, or phone
 * for those allowed to see phones) from anywhere in the desk and admin
 * areas. It asks only the lists the person can already open, so it never
 * shows more than those pages do.
 */
export function FindAnything() {
  const auth = useAuth();
  const [open, setOpen] = useState(false);
  const [text, setText] = useState("");
  const [query, setQuery] = useState("");
  const canVisits = auth.can("order.view_all");
  const canInvoices = auth.can("invoice.view");
  const canCustomers = auth.can("customer.view");
  const links = useAreaLinks();
  const area = useArea();
  const customerBase = area === "admin" || !auth.can("order.create") ? "/admin/customers/" : "/desk/customers/";

  // Ctrl K (Cmd K on a Mac) opens the search from anywhere.
  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k") {
        event.preventDefault();
        setOpen(true);
      }
    };

    window.addEventListener("keydown", onKey);

    return () => window.removeEventListener("keydown", onKey);
  }, []);

  useEffect(() => {
    const timer = setTimeout(() => setQuery(text.trim()), 300);

    return () => clearTimeout(timer);
  }, [text]);

  const results = useQuery({
    queryKey: ["find-anything", query, canVisits, canInvoices, canCustomers],
    enabled: query.length >= 2,
    queryFn: async (): Promise<Results> => {
      const [visits, invoices, customers] = await Promise.all([
        canVisits ? apiFetch<Order[]>("orders", { query: { "filter[q]": query, "filter[status]": "all" } }).then((result) => result.data) : Promise.resolve([]),
        canInvoices ? apiFetch<InvoiceSummary[]>("invoices", { query: { "filter[q]": query } }).then((result) => result.data) : Promise.resolve([]),
        canCustomers ? apiFetch<Customer[]>("customers", { query: { "filter[q]": query } }).then((result) => result.data) : Promise.resolve([]),
      ]);

      return { visits: visits.slice(0, LIMIT), invoices: invoices.slice(0, LIMIT), customers: customers.slice(0, LIMIT) };
    },
  });

  if (!canVisits && !canInvoices && !canCustomers) {
    return null;
  }

  const close = () => {
    setOpen(false);
    setText("");
  };
  const data = results.data;
  const nothing = data && data.visits.length + data.invoices.length + data.customers.length === 0;

  return (
    <Dialog open={open} onOpenChange={(next) => (next ? setOpen(true) : close())}>
      <DialogTrigger
        aria-label="Search visits, customers, bills"
        className="inline-flex h-11 shrink-0 items-center gap-2.5 rounded-xl border border-input bg-[#faf8fc] px-3 text-left text-muted-foreground hover:bg-muted sm:w-[min(26rem,40vw)] sm:flex-initial"
      >
        <Search className="size-[17px]" aria-hidden />
        <span className="hidden flex-1 truncate text-sm sm:inline">Search visits, customers, bills</span>
        <kbd className="hidden rounded-md border border-input bg-card px-1.5 py-0.5 font-sans text-[11px] text-muted-foreground xl:inline">Ctrl K</kbd>
      </DialogTrigger>
      <DialogContent className="top-24 max-w-xl translate-y-0">
        <DialogTitle>Find</DialogTitle>
        <DialogDescription>A visit reference (V-...), an invoice number (INV-...) or a customer&apos;s name{auth.can("customer.contact") ? " or phone" : ""}.</DialogDescription>
        <Input autoFocus className="mt-3" aria-label="Find a visit, invoice or customer" placeholder="Type at least 2 characters" value={text} onChange={(event) => setText(event.target.value)} />
        <div className="mt-3 max-h-[60vh] space-y-4 overflow-y-auto text-sm" aria-live="polite">
          {results.isFetching && !data ? <p className="text-muted-foreground">Looking...</p> : null}
          {results.isError ? <p className="text-destructive">{results.error.message}</p> : null}
          {nothing ? <p className="text-muted-foreground">Nothing found for &ldquo;{query}&rdquo;.</p> : null}
          {data && data.visits.length > 0 ? (
            <Group title="Visits">
              {data.visits.map((visit) => (
                <ResultLink key={visit.id} icon={Scissors} href={links.visit(visit.id)} onPick={close} main={`${visit.reference}, ${visit.customer_name}`} side={visit.status === "open" ? "Open" : visit.status === "cancelled" ? "Cancelled" : "Billed"} />
              ))}
            </Group>
          ) : null}
          {data && data.invoices.length > 0 ? (
            <Group title="Invoices">
              {data.invoices.map((invoice) => (
                <ResultLink
                  key={invoice.id}
                  icon={Receipt}
                  href={links.invoice(invoice.id)}
                  onPick={close}
                  main={`${invoice.number_printed}, ${invoice.order.customer_name}`}
                  side={invoice.balance_kobo ? `${formatKobo(invoice.balance_kobo)} owed` : formatKobo(invoice.total_kobo)}
                />
              ))}
            </Group>
          ) : null}
          {data && data.customers.length > 0 ? (
            <Group title="Customers">
              {data.customers.map((customer) => (
                <ResultLink key={customer.id} icon={UserRound} href={`${customerBase}edit/?id=${customer.id}`} onPick={close} main={customer.name} side={customer.phone_display ?? ""} />
              ))}
            </Group>
          ) : null}
        </div>
      </DialogContent>
    </Dialog>
  );
}

function Group({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section aria-label={title}>
      <h2 className="mx-2.5 mb-1 font-sans text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">{title}</h2>
      <ul className="space-y-0.5">{children}</ul>
    </section>
  );
}

function ResultLink({ href, main, side, icon: Icon, onPick }: { href: string; main: string; side: string; icon: LucideIcon; onPick: () => void }) {
  return (
    <li>
      <Link href={href} onClick={onPick} className="flex items-center gap-3 rounded-[10px] p-2.5 hover:bg-muted">
        <span className="flex size-8 shrink-0 items-center justify-center rounded-[9px] bg-muted text-primary">
          <Icon className="size-4" aria-hidden />
        </span>
        <span className="min-w-0 flex-1 truncate font-semibold">{main}</span>
        <span className="shrink-0 text-xs text-muted-foreground tabular-nums">{side}</span>
      </Link>
    </li>
  );
}
