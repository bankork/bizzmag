"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { Download, LayoutGrid, MoreHorizontal, Plus, Repeat, Rows3, Search, UserRound, UserPlus, UsersRound, Wallet } from "lucide-react";
import { cn } from "cn";
import { AddCustomerDialog } from "@/components/customers/add-customer-dialog";
import { avatarTone, customersCsv, downloadText, lastVisitLabel, TAGS, tagOf } from "@/components/customers/customer-format";
import { Pager } from "@/components/shared/data-table";
import { EmptyState, FigureCard, initials, UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { useToast } from "@/components/shared/toast";
import { Alert } from "@/components/ui/alert";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Skeleton } from "@/components/ui/skeleton";
import { useCustomers, type CustomerFilters } from "@/lib/api/customers";
import type { Customer, CustomerSegment, CustomerSort } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatKobo } from "@/lib/money";

const SEGMENTS: { key: CustomerSegment; label: string }[] = [
  { key: "all", label: "All" },
  { key: "regular", label: "Regulars" },
  { key: "new", label: "New" },
  { key: "owing", label: "Owe a balance" },
  { key: "removed", label: "Data removed" },
];

const SORTS: { key: CustomerSort; label: string }[] = [
  { key: "recent", label: "Last visit, newest" },
  { key: "name", label: "Name, A to Z" },
  { key: "spent", label: "Most spent" },
  { key: "balance", label: "Highest balance" },
  { key: "visits", label: "Most visits" },
];

/** Add customer for the page header, for people who may register one. */
export function CustomerActions({ basePath, imports = false }: { basePath: string; imports?: boolean }) {
  const auth = useAuth();

  return (
    <>
      {imports && auth.can("import.run") ? (
        <Link href="/admin/imports/" className="inline-flex h-11 items-center gap-2 rounded-xl border border-input bg-card px-3.5 text-sm font-semibold text-accent-foreground hover:bg-muted">
          <UserPlus className="size-4" aria-hidden />
          Import CSV
        </Link>
      ) : null}
      {auth.can("customer.manage") ? <AddCustomerDialog basePath={basePath} /> : null}
    </>
  );
}

/**
 * Customers (FR-CUS-008, the bizzmag design): everyone who has visited, with
 * what they spend and what they owe. Segments, search as you type (name, or
 * phone for people who may see numbers), sort, table or cards, and a
 * selection that can be downloaded. `basePath` keeps the person in their
 * own area: /desk/customers/ or /admin/customers/.
 */
export function CustomerList({ basePath }: { basePath: string }) {
  const auth = useAuth();
  const toast = useToast();
  const showContact = auth.can("customer.view_contact");
  const canVisit = auth.can("order.create");
  const [search, setSearch] = useState("");
  const [view, setView] = useState<"table" | "grid">("table");
  const [filters, setFilters] = useState<CustomerFilters>({ q: "", segment: "all", sort: "recent", page: 1, perPage: 25 });
  const [selected, setSelected] = useState<Map<number, Customer>>(new Map());
  const customers = useCustomers(filters);
  const counts = customers.data?.counts;
  const summary = customers.data?.summary;
  const rows = customers.data?.customers;
  const withMoney = summary !== undefined;

  // Search as the person types, a moment after they stop.
  useEffect(() => {
    const timer = setTimeout(() => setFilters((current) => (current.q === search.trim() ? current : { ...current, q: search.trim(), page: 1 })), 300);

    return () => clearTimeout(timer);
  }, [search]);

  const toggle = (customer: Customer) =>
    setSelected((current) => {
      const next = new Map(current);

      if (next.has(customer.id)) {
        next.delete(customer.id);
      } else {
        next.set(customer.id, customer);
      }

      return next;
    });
  const allOnPage = Boolean(rows && rows.length > 0 && rows.every((customer) => selected.has(customer.id)));
  const togglePage = () =>
    setSelected((current) => {
      const next = new Map(current);
      rows?.forEach((customer) => (allOnPage ? next.delete(customer.id) : next.set(customer.id, customer)));

      return next;
    });
  const exportRows = (list: Customer[]) => {
    downloadText(`customers-${new Date().toISOString().slice(0, 10)}.csv`, customersCsv(list));
    toast(`${list.length} ${list.length === 1 ? "customer" : "customers"} downloaded`);
  };
  const monthName = new Intl.DateTimeFormat("en-NG", { month: "long", timeZone: "Africa/Lagos" }).format(new Date());

  return (
    <div className="flex flex-col gap-[22px]">
      {withMoney ? (
        <ul aria-label="Customer figures" className="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-4">
          <FigureCard icon={UsersRound} label="Customers" value={summary.customers} trend={`+${summary.added_this_month}`} note="added this month" />
          <FigureCard icon={Repeat} label="Regulars" value={summary.regulars} trend={summary.customers > 0 ? `${Math.round((summary.regulars / summary.customers) * 100)}%` : "0%"} note="have six visits or more" />
          <FigureCard icon={UserPlus} label="New this month" value={summary.first_visit_this_month} trend="First" note={`visit in ${monthName}`} />
          <FigureCard icon={Wallet} label="Owed by customers" value={formatKobo(summary.owed_kobo)} trend={summary.owing} note={summary.owing === 1 ? "customer with a balance" : "customers with a balance"} dark />
        </ul>
      ) : null}

      <section aria-label="Customer list" className="rounded-[18px] border bg-card">
        {withMoney ? (
          <div className="px-5">
            <UnderlineTabs label="Segment">
              {SEGMENTS.map((segment) => (
                <UnderlineTab key={segment.key} active={filters.segment === segment.key} count={counts?.[segment.key]} onClick={() => setFilters((current) => ({ ...current, segment: segment.key, page: 1 }))}>
                  {segment.label}
                </UnderlineTab>
              ))}
            </UnderlineTabs>
          </div>
        ) : null}

        <div className="flex flex-wrap items-center gap-2.5 px-5 py-4">
          <div role="search" className="relative min-w-[220px] flex-1">
            <Search className="pointer-events-none absolute top-3 left-3.5 size-[17px] text-muted-foreground" aria-hidden />
            <label htmlFor="customer-search" className="sr-only">
              Search customers
            </label>
            <Input id="customer-search" placeholder={showContact ? "Name, phone, or last 4 digits" : "Name"} value={search} onChange={(event) => setSearch(event.target.value)} className="h-[42px] pl-10" />
          </div>
          {withMoney ? (
            <div className="flex items-center gap-2">
              <label htmlFor="customer-sort" className="text-[13px] text-muted-foreground">
                Sort
              </label>
              <NativeSelect id="customer-sort" value={filters.sort} onChange={(event) => setFilters((current) => ({ ...current, sort: event.target.value as CustomerSort, page: 1 }))} className="h-[42px] w-auto">
                {SORTS.map((sort) => (
                  <option key={sort.key} value={sort.key}>
                    {sort.label}
                  </option>
                ))}
              </NativeSelect>
            </div>
          ) : null}
          <div role="group" aria-label="View" className="flex gap-0.5 rounded-xl bg-[#efe8f4] p-1">
            {(
              [
                ["table", "Table", Rows3],
                ["grid", "Grid", LayoutGrid],
              ] as const
            ).map(([key, label, Icon]) => (
              <button
                key={key}
                type="button"
                aria-pressed={view === key}
                onClick={() => setView(key)}
                className={cn("flex h-[34px] items-center gap-1.5 rounded-[9px] px-3 text-[13px]", view === key ? "bg-card font-semibold text-[#3f1c60] shadow-[0_1px_2px_rgba(30,14,38,0.12)]" : "text-muted-foreground")}
              >
                <Icon className="size-4" aria-hidden />
                {label}
              </button>
            ))}
          </div>
          <button
            type="button"
            onClick={() => rows && exportRows(rows)}
            disabled={!rows || rows.length === 0}
            className="flex h-[42px] items-center gap-2 rounded-xl border border-input bg-card px-3.5 text-sm font-semibold text-[#3f1c60] hover:bg-muted disabled:opacity-50"
          >
            <Download className="size-4" aria-hidden />
            Export
          </button>
        </div>

        {selected.size > 0 ? (
          <div role="region" aria-label="Selected customers" className="mx-5 mb-4 flex flex-wrap items-center gap-2.5 rounded-xl bg-plum px-3.5 py-2.5 text-white">
            <span className="font-semibold">{selected.size} selected</span>
            <span className="flex-1" />
            <button type="button" onClick={() => exportRows([...selected.values()])} className="h-[34px] rounded-[9px] bg-white/10 px-3 text-[13px] font-semibold hover:bg-white/15">
              Export selected
            </button>
            <button type="button" onClick={() => setSelected(new Map())} className="h-[34px] rounded-[9px] px-3 text-[13px] font-bold text-[#f5e3b3]">
              Clear
            </button>
          </div>
        ) : null}

        {customers.isError ? (
          <Alert variant="destructive" className="mx-5 mb-4">
            {customers.error.message}
          </Alert>
        ) : null}

        {rows && rows.length === 0 ? (
          <div className="px-5 pb-5">
            <EmptyState icon={UsersRound} title={filters.q ? "No customer matches this" : "No customers here yet"}>
              {filters.q ? (
                <>
                  <p>Try part of the name{showContact ? ", or the last four digits of the phone" : ""}.</p>
                  <button type="button" onClick={() => setSearch("")} className="mt-3 h-10 rounded-xl border border-input bg-card px-3.5 font-semibold text-[#3f1c60]">
                    Clear search
                  </button>
                </>
              ) : (
                "Customers appear here once they are added or visit."
              )}
            </EmptyState>
          </div>
        ) : view === "table" ? (
          <div className="overflow-x-auto">
            <table aria-label="Customers" aria-busy={customers.isPending || customers.isPlaceholderData} className="w-full min-w-[760px] text-sm">
              <thead>
                <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
                  <th scope="col" className="w-12 py-3 pr-0 pl-5">
                    <input type="checkbox" aria-label="Select all on this page" checked={allOnPage} onChange={togglePage} className="size-[18px] accent-primary" />
                  </th>
                  <th scope="col" className="p-3">
                    Customer
                  </th>
                  {withMoney ? (
                    <>
                      <th scope="col" className="w-[120px] p-3">
                        Segment
                      </th>
                      <th scope="col" className="w-[70px] p-3 text-right">
                        Visits
                      </th>
                      <th scope="col" className="w-[130px] p-3">
                        Last visit
                      </th>
                      <th scope="col" className="w-[130px] p-3 text-right">
                        Spent
                      </th>
                      <th scope="col" className="w-[130px] p-3 text-right">
                        Owes
                      </th>
                    </>
                  ) : null}
                  <th scope="col" className="w-16 py-3 pr-5 pl-3">
                    <span className="sr-only">Actions</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {!rows
                  ? Array.from({ length: 6 }, (_, index) => (
                      <tr key={index} className="border-t border-[#f3eff6]">
                        <td colSpan={withMoney ? 8 : 3} className="px-5 py-3">
                          <Skeleton className="h-[38px] rounded-[10px]" />
                        </td>
                      </tr>
                    ))
                  : rows.map((customer) => (
                      <Row key={customer.id} customer={customer} basePath={basePath} withMoney={withMoney} showContact={showContact} canVisit={canVisit} checked={selected.has(customer.id)} onToggle={() => toggle(customer)} />
                    ))}
              </tbody>
            </table>
          </div>
        ) : (
          <ul aria-label="Customer cards" className="grid grid-cols-[repeat(auto-fill,minmax(250px,1fr))] gap-4 px-5 pt-1 pb-5">
            {!rows
              ? Array.from({ length: 6 }, (_, index) => <Skeleton key={index} className="h-[236px] rounded-[18px]" />)
              : rows.map((customer) => <Card key={customer.id} customer={customer} basePath={basePath} withMoney={withMoney} showContact={showContact} checked={selected.has(customer.id)} onToggle={() => toggle(customer)} />)}
          </ul>
        )}

        <div className="border-t px-5 py-3.5">
          <Pager
            pagination={customers.data?.pagination}
            onPage={(page) => setFilters((current) => ({ ...current, page }))}
            onPageSize={(perPage) => setFilters((current) => ({ ...current, perPage, page: 1 }))}
            noun="customer"
          />
        </div>
      </section>
    </div>
  );
}

function phoneOf(customer: Customer, showContact: boolean): string {
  if (customer.is_removed) {
    return "Personal data removed";
  }

  return showContact ? customer.phone_display || "No phone" : customer.has_phone ? "Phone on file" : "No phone";
}

function Tag({ customer }: { customer: Customer }) {
  const tag = TAGS[tagOf(customer)];

  return <span className={cn("rounded-full px-2.5 py-[3px] text-xs font-semibold whitespace-nowrap", tag.className)}>{tag.label}</span>;
}

type RowProps = { customer: Customer; basePath: string; withMoney: boolean; showContact: boolean; checked: boolean; onToggle: () => void };

function Row({ customer, basePath, withMoney, showContact, canVisit, checked, onToggle }: RowProps & { canVisit: boolean }) {
  const href = `${basePath}edit/?id=${customer.id}`;
  const owes = customer.owes_kobo ?? 0;

  return (
    <tr className={cn("border-t border-[#f3eff6] hover:bg-[#fbf8fd]", checked && "bg-[#faf6fd]")}>
      <td className="py-3 pr-0 pl-5">
        <input type="checkbox" aria-label={`Select ${customer.name}`} checked={checked} onChange={onToggle} className="size-[18px] accent-primary" />
      </td>
      <td className="p-3">
        <span className="flex items-center gap-3">
          <span aria-hidden className={cn("flex size-[38px] shrink-0 items-center justify-center rounded-full text-[13px] font-bold", avatarTone(customer.id))}>
            {customer.is_removed ? "?" : initials(customer.name)}
          </span>
          <span className="min-w-0">
            <Link href={href} className="block font-semibold hover:text-primary">
              {customer.name}
            </Link>
            <span className="block text-xs text-muted-foreground tabular-nums">{phoneOf(customer, showContact)}</span>
          </span>
        </span>
      </td>
      {withMoney ? (
        <>
          <td className="p-3">
            <Tag customer={customer} />
          </td>
          <td className="p-3 text-right tabular-nums">{customer.visits ?? 0}</td>
          <td className="p-3 text-[#3d3342]">{lastVisitLabel(customer.last_visit_at)}</td>
          <td className="p-3 text-right font-semibold tabular-nums">{formatKobo(customer.spent_kobo ?? 0)}</td>
          <td className={cn("p-3 text-right tabular-nums", owes > 0 ? "font-bold text-[#8f5300]" : "text-[#7a6e80]")}>{owes > 0 ? formatKobo(owes) : "Nothing"}</td>
        </>
      ) : null}
      <td className="py-3 pr-5 pl-3">
        <RowMenu customer={customer} href={href} canVisit={canVisit && !customer.is_removed} />
      </td>
    </tr>
  );
}

function RowMenu({ customer, href, canVisit }: { customer: Customer; href: string; canVisit: boolean }) {
  const [open, setOpen] = useState(false);
  const box = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) {
      return;
    }

    const close = (event: MouseEvent | KeyboardEvent) => {
      if (event instanceof KeyboardEvent ? event.key === "Escape" : !box.current?.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener("mousedown", close);
    document.addEventListener("keydown", close);

    return () => {
      document.removeEventListener("mousedown", close);
      document.removeEventListener("keydown", close);
    };
  }, [open]);

  return (
    <div ref={box} className="relative flex justify-end">
      <button
        type="button"
        aria-label={`Actions for ${customer.name}`}
        aria-expanded={open}
        aria-haspopup="menu"
        onClick={() => setOpen(!open)}
        className="flex size-9 items-center justify-center rounded-[10px] text-muted-foreground hover:bg-[#f3eef7] hover:text-primary"
      >
        <MoreHorizontal className="size-[18px]" aria-hidden />
      </button>
      {open ? (
        <div role="menu" className="absolute top-10 right-0 z-20 flex w-52 flex-col rounded-[14px] border bg-card p-1.5 shadow-[0_18px_40px_-16px_rgba(30,14,38,0.35)]">
          <Link role="menuitem" href={href} className="flex items-center gap-2.5 rounded-[9px] px-2.5 py-[9px] text-sm hover:bg-[#f6f2f9]">
            <UserRound className="size-4 text-muted-foreground" aria-hidden />
            Open profile
          </Link>
          {canVisit ? (
            <Link role="menuitem" href={`/desk/visits/new/?customer=${customer.id}`} className="flex items-center gap-2.5 rounded-[9px] px-2.5 py-[9px] text-sm hover:bg-[#f6f2f9]">
              <Plus className="size-4 text-muted-foreground" aria-hidden />
              Start a visit
            </Link>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

function Card({ customer, basePath, withMoney, showContact, checked, onToggle }: RowProps) {
  const href = `${basePath}edit/?id=${customer.id}`;
  const owes = customer.owes_kobo ?? 0;

  return (
    <li className={cn("flex flex-col gap-3 rounded-[18px] border bg-card p-4 transition-[transform,box-shadow] hover:-translate-y-0.5 hover:shadow-[0_10px_30px_-12px_rgba(46,16,66,0.28)]", checked && "border-primary")}>
      <div className="flex items-start justify-between">
        <span aria-hidden className={cn("flex size-[52px] items-center justify-center rounded-2xl font-heading text-[17px] font-extrabold", avatarTone(customer.id))}>
          {customer.is_removed ? "?" : initials(customer.name)}
        </span>
        <input type="checkbox" aria-label={`Select ${customer.name}`} checked={checked} onChange={onToggle} className="size-[18px] accent-primary" />
      </div>
      <div>
        <Link href={href} className="font-heading text-base font-bold hover:text-primary">
          {customer.name}
        </Link>
        <p className="text-xs text-muted-foreground tabular-nums">{phoneOf(customer, showContact)}</p>
      </div>
      {withMoney ? (
        <>
          <div className="flex flex-wrap gap-1.5">
            <Tag customer={customer} />
          </div>
          <dl className="grid grid-cols-3 gap-2 rounded-xl bg-[#faf8fc] p-3">
            <div>
              <dt className="text-[11px] text-muted-foreground">Visits</dt>
              <dd className="font-bold tabular-nums">{customer.visits ?? 0}</dd>
            </div>
            <div>
              <dt className="text-[11px] text-muted-foreground">Spent</dt>
              <dd className="truncate font-bold tabular-nums">{formatKobo(customer.spent_kobo ?? 0)}</dd>
            </div>
            <div>
              <dt className="text-[11px] text-muted-foreground">Owes</dt>
              <dd className={cn("truncate font-bold tabular-nums", owes > 0 && "text-[#8f5300]")}>{formatKobo(owes)}</dd>
            </div>
          </dl>
        </>
      ) : null}
      <div className="flex items-center justify-between text-xs text-muted-foreground">
        <span>{withMoney ? (customer.last_visit_at ? `Last visit ${lastVisitLabel(customer.last_visit_at).toLowerCase()}` : "No visits yet") : ""}</span>
        <Link href={href} className="font-semibold text-primary hover:underline">
          Open
        </Link>
      </div>
    </li>
  );
}
