"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { KeyRound, LayoutGrid, LogIn, Rows3, Scissors, Search, UserRound, Users, type LucideIcon } from "lucide-react";
import { cn } from "cn";
import { DataTable, Pager, type Column } from "@/components/shared/data-table";
import { Avatar, EmptyState, UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { Alert } from "@/components/ui/alert";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { useUsers, type StaffGroup, type UserFilters } from "@/lib/api/admin";
import type { StaffUser } from "@/lib/api/types";
import { formatDateTime, formatPhone } from "@/lib/format";

type Row = StaffUser & { services_this_month?: number | null };

const GROUPS: { key: StaffGroup; label: string }[] = [
  { key: "everyone", label: "Everyone" },
  { key: "salon_work", label: "Salon work" },
  { key: "desk", label: "Front desk" },
  { key: "leads", label: "Owner and supervisors" },
  { key: "disabled", label: "Disabled" },
];

/**
 * Admin › Staff (the bizzmag design): who can sign in, what they may do,
 * and how much work they are credited with this month. Grouped by role,
 * searchable, as a table or as cards, page by page.
 */
export function StaffList() {
  const [search, setSearch] = useState("");
  const [view, setView] = useState<"table" | "cards">("table");
  const [filters, setFilters] = useState<UserFilters>({ q: "", group: "everyone", page: 1, perPage: 25 });
  const users = useUsers(filters);
  const counts = users.data?.counts;
  const summary = users.data?.summary;

  // Search as the person types, a moment after they stop.
  useEffect(() => {
    const timer = setTimeout(() => setFilters((current) => (current.q === search.trim() ? current : { ...current, q: search.trim(), page: 1 })), 300);

    return () => clearTimeout(timer);
  }, [search]);

  const columns: Column<Row>[] = [
    {
      key: "name",
      header: "Name",
      cell: (user) => (
        <span className="flex items-center gap-3">
          <Avatar name={user.name} />
          <span className="min-w-0">
            <span className="block">{user.name}</span>
            <span className="block truncate text-xs font-normal text-muted-foreground">{formatPhone(user.phone) || user.email}</span>
          </span>
        </span>
      ),
    },
    {
      key: "roles",
      header: "Role",
      cell: (user) => (
        <span className="flex flex-wrap gap-1.5">
          {user.roles.map((role) => (
            <span key={role.id} className="rounded-full bg-[#f3eef7] px-2.5 py-0.5 text-xs font-semibold text-primary">
              {role.name}
            </span>
          ))}
        </span>
      ),
    },
    { key: "does", header: "Does", hideBelow: "lg", cell: (user) => <span className="text-[13px] text-[#3d3342]">{user.employee_profile?.job_title ?? (user.employee_profile ? "Salon work" : "No salon work")}</span> },
    { key: "month", header: "This month", align: "right", hideBelow: "md", cell: (user) => <span className="font-semibold">{user.services_this_month ?? "-"}</span> },
    { key: "login", header: "Last signed in", hideBelow: "md", cell: (user) => <span className="text-[13px] text-[#3d3342]">{user.last_login_at ? formatDateTime(user.last_login_at) : "Never"}</span> },
    { key: "status", header: "Status", cell: (user) => <StatusChip user={user} /> },
  ];

  return (
    <div className="flex flex-col gap-[22px]">
      <ul aria-label="Team figures" className="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-4">
        <Figure icon={Users} label="Team" value={counts?.everyone} note={counts ? `${counts.disabled} disabled, kept for the records` : undefined} />
        <Figure icon={LogIn} label="Signed in today" value={summary?.signed_in_today} note={summary ? `Out of ${summary.accounts} accounts` : undefined} />
        <Figure icon={Scissors} label="Services this month" value={summary?.services_this_month} note={summary ? `Credited across ${summary.credited_people} ${summary.credited_people === 1 ? "person" : "people"}` : undefined} dark />
        <Figure icon={KeyRound} label="Need a new password" value={summary?.need_new_password} note="Signed in with a temporary one" warn={Boolean(summary?.need_new_password)} />
      </ul>

      <section aria-label="Staff list" className="overflow-hidden rounded-[18px] border bg-card">
        <div className="px-5">
          <UnderlineTabs label="Group">
            {GROUPS.map((group) => (
              <UnderlineTab key={group.key} active={filters.group === group.key} count={counts?.[group.key]} onClick={() => setFilters((current) => ({ ...current, group: group.key, page: 1 }))}>
                {group.label}
              </UnderlineTab>
            ))}
          </UnderlineTabs>
        </div>

        <div className="flex flex-wrap items-center gap-2.5 px-5 py-4">
          <div role="search" className="relative min-w-[220px] flex-1">
            <Search className="pointer-events-none absolute top-3 left-3.5 size-[17px] text-muted-foreground" aria-hidden />
            <label htmlFor="staff-search" className="sr-only">
              Search staff
            </label>
            <Input id="staff-search" placeholder="Name, phone or email" value={search} onChange={(event) => setSearch(event.target.value)} className="h-[42px] pl-10" />
          </div>
          <div role="group" aria-label="View" className="flex gap-0.5 rounded-xl bg-[#efe8f4] p-1">
            {(
              [
                ["table", "Table", Rows3],
                ["cards", "Cards", LayoutGrid],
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
        </div>

        {users.isError ? (
          <Alert variant="destructive" className="mx-5 mb-4">
            {users.error.message}
          </Alert>
        ) : null}

        {view === "table" ? (
          <DataTable
            label="Staff"
            columns={columns}
            rows={users.data?.users}
            rowKey={(user) => user.id}
            rowHref={(user) => `/admin/users/edit/?id=${user.id}`}
            loading={users.isPending || users.isPlaceholderData}
            empty={{ icon: UserRound, title: "Nobody matches", body: "Try another name or phone number." }}
            className="rounded-none border-x-0 border-b-0"
          />
        ) : (
          <StaffCards users={users.data?.users} loading={users.isPending} />
        )}

        <div className="border-t px-5 py-3.5">
          <Pager
            pagination={users.data?.pagination}
            onPage={(page) => setFilters((current) => ({ ...current, page }))}
            onPageSize={(perPage) => setFilters((current) => ({ ...current, perPage, page: 1 }))}
            noun="staff member"
          />
        </div>
      </section>
    </div>
  );
}

function StaffCards({ users, loading }: { users: Row[] | undefined; loading: boolean }) {
  if (loading) {
    return (
      <div className="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4 px-5 pb-5">
        {Array.from({ length: 6 }, (_, index) => (
          <Skeleton key={index} className="h-56 rounded-[18px]" />
        ))}
      </div>
    );
  }

  if (!users || users.length === 0) {
    return (
      <div className="px-5 pb-5">
        <EmptyState icon={UserRound} title="Nobody matches">
          Try another name or phone number.
        </EmptyState>
      </div>
    );
  }

  return (
    <ul aria-label="Staff cards" className="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4 px-5 pt-1 pb-5">
      {users.map((user) => (
        <li key={user.id} className="flex flex-col items-center gap-2.5 rounded-[18px] border bg-card px-4 pt-[22px] pb-4 text-center transition-[transform,box-shadow] hover:-translate-y-0.5 hover:shadow-[0_10px_30px_-12px_rgba(46,16,66,0.28)]">
          <Avatar name={user.name} className="size-14 text-base" />
          <div>
            <Link href={`/admin/users/edit/?id=${user.id}`} className="font-heading text-base font-bold hover:text-primary">
              {user.name}
            </Link>
            <p className="text-xs text-muted-foreground">{user.employee_profile?.job_title ?? user.roles.map((role) => role.name).join(", ")}</p>
          </div>
          <div className="flex flex-wrap justify-center gap-1.5">
            {user.roles.slice(0, 1).map((role) => (
              <span key={role.id} className="rounded-full bg-[#f3eef7] px-2.5 py-0.5 text-xs font-semibold text-primary">
                {role.name}
              </span>
            ))}
            <StatusChip user={user} />
          </div>
          <div className="grid w-full grid-cols-2 gap-2 rounded-xl bg-[#faf8fc] p-2.5 text-left">
            <div>
              <p className="text-[11px] text-muted-foreground">This month</p>
              <p className="font-bold">{user.services_this_month ?? "-"}</p>
            </div>
            <div>
              <p className="text-[11px] text-muted-foreground">Last in</p>
              <p className="truncate font-bold">{user.last_login_at ? new Intl.DateTimeFormat("en-NG", { day: "numeric", month: "short", timeZone: "Africa/Lagos" }).format(new Date(user.last_login_at)) : "Never"}</p>
            </div>
          </div>
          <Link href={`/admin/users/edit/?id=${user.id}`} className="text-[13px] font-semibold text-primary hover:underline">
            Open profile
          </Link>
        </li>
      ))}
    </ul>
  );
}

function StatusChip({ user }: { user: StaffUser }) {
  const [label, className] = !user.is_active
    ? ["Disabled", "bg-[#f6f3f8] text-[#5a4e60]"]
    : user.must_change_password
      ? ["New password needed", "bg-warning-soft text-warning"]
      : ["Active", "bg-success-soft text-success"];

  return <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap", className)}>{label}</span>;
}

function Figure({ icon: Icon, label, value, note, dark = false, warn = false }: { icon: LucideIcon; label: string; value: number | undefined; note?: string; dark?: boolean; warn?: boolean }) {
  return (
    <li className={cn("flex flex-col gap-0.5 rounded-[18px] p-[18px]", dark ? "bg-[#2a1433] text-white" : "border bg-card")}>
      <div className="flex items-center justify-between gap-2">
        <span className={cn("text-[13px] font-semibold", dark ? "text-[#e8d9a8]" : "text-muted-foreground")}>{label}</span>
        <span className={cn("flex size-[34px] items-center justify-center rounded-[10px]", dark ? "bg-gold/15 text-gold" : warn ? "bg-warning-soft text-warning" : "bg-[#f3eef7] text-primary")}>
          <Icon className="size-[17px]" aria-hidden />
        </span>
      </div>
      <p className="mt-2 mb-0.5 font-heading text-[30px] font-extrabold tracking-[-0.02em] tabular-nums">{value ?? "-"}</p>
      {note ? <p className={cn("text-xs", dark ? "text-[#cdbfd6]" : "text-muted-foreground")}>{note}</p> : null}
    </li>
  );
}
