"use client";

import Link from "next/link";
import { Fragment, useEffect, useState } from "react";
import { ChevronDown, Download, FileSearch } from "lucide-react";
import { cn } from "cn";
import { downloadText } from "@/components/customers/customer-format";
import { Pager } from "@/components/shared/data-table";
import { EmptyState, initials } from "@/components/shared/kit";
import { useToast } from "@/components/shared/toast";
import { Alert } from "@/components/ui/alert";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Skeleton } from "@/components/ui/skeleton";
import { useUsers } from "@/lib/api/admin";
import { useAudit } from "@/lib/api/reporting";
import type { AuditFilters, AuditKind } from "@/lib/api/types";
import { useAreaLinks } from "@/lib/area-links";
import { formatDateTime } from "@/lib/format";

const KINDS: Record<AuditKind, { label: string; className: string }> = {
  money: { label: "Money", className: "bg-gold-soft text-[#7a5a12]" },
  price: { label: "Prices", className: "bg-info-soft text-info" },
  access: { label: "Sign-in and access", className: "bg-danger-soft text-[#a1202a]" },
  settings: { label: "Settings and roles", className: "bg-[#f3eef7] text-primary" },
  visit: { label: "Visits and work", className: "bg-success-soft text-success" },
  other: { label: "Other", className: "bg-[#f1eff2] text-[#5a4e60]" },
};

const WHENS = [
  { key: "today", label: "Today", days: 0 },
  { key: "week", label: "7 days", days: 6 },
  { key: "month", label: "30 days", days: 29 },
  { key: "all", label: "All", days: null },
] as const;

type When = (typeof WHENS)[number]["key"];

/** The salon's calendar day, `days` ago, as YYYY-MM-DD. */
function dayAgo(days: number): string {
  return new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lagos" }).format(new Date(Date.now() - days * 86_400_000));
}

/**
 * Admin › Audit log (FR-AUD-007, FR-AUD-008, the bizzmag design): every
 * change to money, prices, people and settings, who made it, when, from
 * where and what it was before. Searched by name, visit or reason, by
 * person, kind and period. Read-only.
 */
export function AuditSearch() {
  const toast = useToast();
  const links = useAreaLinks();
  const [search, setSearch] = useState("");
  const [when, setWhen] = useState<When>("week");
  const [filters, setFilters] = useState<AuditFilters>({ page: 1, per_page: 25, from: dayAgo(6) });
  const [open, setOpen] = useState<number | null>(null);
  const audit = useAudit(filters);
  const people = useUsers({ perPage: 100 });
  const rows = audit.data?.items;

  // Search as the person types, a moment after they stop.
  useEffect(() => {
    const timer = setTimeout(() => setFilters((current) => ((current.q ?? "") === search.trim() ? current : { ...current, q: search.trim() || undefined, page: 1 })), 300);

    return () => clearTimeout(timer);
  }, [search]);

  const exportCsv = () => {
    if (!rows) {
      return;
    }

    const cell = (value: string) => {
      const safe = /^[=+\-@]/.test(value) ? `'${value}` : value;

      return /[",\n]/.test(safe) ? `"${safe.replace(/"/g, '""')}"` : safe;
    };
    const csv = [
      ["When", "Who", "Kind", "What happened", "Detail", "Visit", "Reason", "From"],
      ...rows.map((item) => [item.at ?? "", item.actor ?? "System", KINDS[item.kind ?? "other"].label, item.label, item.detail ?? "", item.order_reference ?? "", item.reason ?? "", item.ip_address ?? ""]),
    ]
      .map((row) => row.map(cell).join(","))
      .join("\n");
    downloadText(`audit-${new Date().toISOString().slice(0, 10)}.csv`, csv);
    toast(`${rows.length} ${rows.length === 1 ? "entry" : "entries"} downloaded`);
  };

  return (
    <div className="flex flex-col gap-[22px]">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="min-w-0">
          <h1 className="font-heading text-2xl font-extrabold tracking-[-0.02em] sm:text-[30px]">Audit log</h1>
          <p className="mt-1 max-w-3xl text-muted-foreground">Every change to money, prices, people and settings: who, when, from where, and what it was before. Nothing here can be edited or deleted.</p>
        </div>
        <button type="button" onClick={exportCsv} disabled={!rows || rows.length === 0} className="flex h-11 items-center gap-2 rounded-xl border border-input bg-card px-3.5 text-sm font-semibold text-[#3f1c60] hover:bg-muted disabled:opacity-50">
          <Download className="size-4" aria-hidden />
          Export
        </button>
      </div>

      <section aria-label="Filters" className="flex flex-wrap items-end gap-3 rounded-[18px] border bg-card px-5 py-4">
        <div className="flex min-w-[220px] flex-[2_1_260px] flex-col gap-1.5">
          <label htmlFor="audit-q" className="text-xs font-semibold text-muted-foreground">
            Search
          </label>
          <Input id="audit-q" placeholder="Visit reference, name or reason" value={search} onChange={(event) => setSearch(event.target.value)} className="h-[42px]" />
        </div>
        <div className="flex min-w-[170px] flex-1 flex-col gap-1.5">
          <label htmlFor="audit-who" className="text-xs font-semibold text-muted-foreground">
            Person
          </label>
          <NativeSelect id="audit-who" value={filters.actor_id ?? ""} onChange={(event) => setFilters((current) => ({ ...current, actor_id: event.target.value ? Number(event.target.value) : undefined, page: 1 }))} className="h-[42px]">
            <option value="">Everyone</option>
            {people.data?.users.map((user) => (
              <option key={user.id} value={user.id}>
                {user.name}
              </option>
            ))}
          </NativeSelect>
        </div>
        <div className="flex min-w-[170px] flex-1 flex-col gap-1.5">
          <label htmlFor="audit-kind" className="text-xs font-semibold text-muted-foreground">
            Kind
          </label>
          <NativeSelect id="audit-kind" value={filters.kind ?? ""} onChange={(event) => setFilters((current) => ({ ...current, kind: (event.target.value || undefined) as AuditFilters["kind"], page: 1 }))} className="h-[42px]">
            <option value="">Everything</option>
            <option value="money">Money</option>
            <option value="price">Prices and catalogue</option>
            <option value="access">Sign-in and access</option>
            <option value="settings">Settings and roles</option>
            <option value="visit">Visits and work</option>
          </NativeSelect>
        </div>
        <div role="group" aria-label="When" className="flex gap-0.5 rounded-xl bg-[#efe8f4] p-1">
          {WHENS.map((option) => (
            <button
              key={option.key}
              type="button"
              aria-pressed={when === option.key}
              onClick={() => {
                setWhen(option.key);
                setFilters((current) => ({ ...current, from: option.days === null ? undefined : dayAgo(option.days), page: 1 }));
              }}
              className={cn("h-[34px] rounded-[9px] px-3 text-[13px]", when === option.key ? "bg-card font-semibold text-[#3f1c60] shadow-[0_1px_2px_rgba(30,14,38,0.12)]" : "text-muted-foreground")}
            >
              {option.label}
            </button>
          ))}
        </div>
      </section>

      {audit.isError ? <Alert variant="destructive">{audit.error.message}</Alert> : null}

      <section aria-label="Entries" className="rounded-[18px] border bg-card">
        {rows && rows.length === 0 ? (
          <div className="p-5">
            <EmptyState icon={FileSearch} title="No entries match these filters">
              Try a longer period or fewer filters.
            </EmptyState>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table aria-label="Audit entries" aria-busy={audit.isPending || audit.isPlaceholderData} className="w-full min-w-[960px] text-sm">
              <thead>
                <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
                  <th scope="col" className="w-[150px] py-3 pr-3 pl-5">
                    When
                  </th>
                  <th scope="col" className="w-[190px] p-3">
                    Who
                  </th>
                  <th scope="col" className="w-[160px] p-3">
                    Kind
                  </th>
                  <th scope="col" className="p-3">
                    What happened
                  </th>
                  <th scope="col" className="w-[140px] p-3">
                    From
                  </th>
                  <th scope="col" className="w-14 py-3 pr-5 pl-3">
                    <span className="sr-only">Details</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {!rows
                  ? Array.from({ length: 8 }, (_, index) => (
                      <tr key={index} className="border-t border-[#f3eff6]">
                        <td colSpan={6} className="px-5 py-3">
                          <Skeleton className="h-8" />
                        </td>
                      </tr>
                    ))
                  : rows.map((item) => {
                      const expanded = open === item.id;
                      const kind = KINDS[item.kind ?? "other"];

                      return (
                        <Fragment key={item.id}>
                          <tr className={cn("border-t border-[#f3eff6] align-top hover:bg-[#fbf8fd]", expanded && "bg-[#fbf8fd]")}>
                            <td className="py-3 pr-3 pl-5 text-[13px] whitespace-nowrap">{item.at ? formatDateTime(item.at) : ""}</td>
                            <td className="p-3">
                              <span className="flex items-center gap-2.5">
                                <span aria-hidden className="flex size-7 shrink-0 items-center justify-center rounded-full bg-[#f3eef7] text-[11px] font-bold text-primary">
                                  {item.actor ? initials(item.actor) : "S"}
                                </span>
                                <span className="text-[13px] font-semibold">{item.actor ?? "System"}</span>
                              </span>
                            </td>
                            <td className="p-3">
                              <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap", kind.className)}>{kind.label}</span>
                            </td>
                            <td className="p-3 text-[13px]">
                              <span className="font-semibold">{item.label}</span>
                              {item.sod_exempt ? <span className="ml-2 rounded-full bg-warning-soft px-2 py-0.5 text-[11px] font-semibold text-warning">Owner, own record</span> : null}
                              {item.detail ? <span className="text-[#3d3342]">: {item.detail}</span> : null}
                              {item.order_id ? (
                                <>
                                  {" "}
                                  <Link href={links.visit(item.order_id)} className="font-semibold whitespace-nowrap text-primary hover:underline">
                                    {item.order_reference ?? "Visit"}
                                  </Link>
                                </>
                              ) : null}
                              {item.reason ? <span className="block text-xs text-muted-foreground">Reason: {item.reason}</span> : null}
                            </td>
                            <td className="p-3 text-xs text-muted-foreground tabular-nums">{item.ip_address ?? "System"}</td>
                            <td className="py-2 pr-5 pl-3">
                              <button
                                type="button"
                                aria-expanded={expanded}
                                aria-label="Show details"
                                onClick={() => setOpen(expanded ? null : item.id)}
                                className="flex size-[34px] items-center justify-center rounded-[10px] text-muted-foreground hover:bg-[#f3eef7] hover:text-primary"
                              >
                                <ChevronDown className={cn("size-4 transition-transform", expanded && "rotate-180")} aria-hidden />
                              </button>
                            </td>
                          </tr>
                          {expanded ? (
                            <tr className="bg-[#fbf8fd]">
                              <td colSpan={6} className="px-5 pb-4">
                                <div className="grid gap-2.5 sm:grid-cols-2">
                                  <Change title="Before" values={item.before} tone="before" />
                                  <Change title="After" values={item.after} tone="after" />
                                </div>
                                <p className="mt-2 text-xs text-muted-foreground">
                                  {item.reason ? `Reason given: "${item.reason}" · ` : ""}Entry {item.id}
                                </p>
                              </td>
                            </tr>
                          ) : null}
                        </Fragment>
                      );
                    })}
              </tbody>
            </table>
          </div>
        )}
        <div className="border-t px-5 py-3.5">
          <Pager
            pagination={audit.data?.pagination}
            onPage={(page) => setFilters((current) => ({ ...current, page }))}
            onPageSize={(perPage) => setFilters((current) => ({ ...current, per_page: perPage, page: 1 }))}
            noun="record"
          />
        </div>
      </section>
    </div>
  );
}

function Change({ title, values, tone }: { title: string; values: Record<string, unknown> | null | undefined; tone: "before" | "after" }) {
  const entries = Object.entries(values ?? {});

  return (
    <div className={cn("rounded-xl border px-3.5 py-3", tone === "before" ? "border-[#f5d9db] bg-[#fdf3f3]" : "border-[#cfe8da] bg-[#f2faf5]")}>
      <p className={cn("text-[11px] font-bold tracking-[0.06em] uppercase", tone === "before" ? "text-[#a1202a]" : "text-success")}>{title}</p>
      {entries.length === 0 ? (
        <p className="text-[13px] text-[#3d3342]">Nothing recorded</p>
      ) : (
        <dl className="text-[13px] text-[#3d3342]">
          {entries.map(([key, value]) => (
            <div key={key} className="flex gap-1.5">
              <dt className="text-muted-foreground">{key.replace(/_/g, " ")}:</dt>
              <dd className="min-w-0 break-words">{typeof value === "object" && value !== null ? JSON.stringify(value) : String(value)}</dd>
            </div>
          ))}
        </dl>
      )}
    </div>
  );
}
