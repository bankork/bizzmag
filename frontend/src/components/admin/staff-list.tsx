"use client";

import { useState } from "react";
import { Search, UserRound } from "lucide-react";
import { DataTable, Pager, type Column } from "@/components/shared/data-table";
import { Avatar, Segmented, SegmentedButton } from "@/components/shared/kit";
import { AddStaffDialog } from "@/components/admin/add-staff-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { useUsers, type UserFilters } from "@/lib/api/admin";
import type { StaffUser } from "@/lib/api/types";
import { formatDateTime, formatPhone } from "@/lib/format";

const STATUSES: { key: NonNullable<UserFilters["status"]>; label: string }[] = [
  { key: "", label: "Everyone" },
  { key: "active", label: "Active" },
  { key: "disabled", label: "Disabled" },
];

export function StaffList() {
  const [search, setSearch] = useState("");
  const [filters, setFilters] = useState<UserFilters>({ q: "", status: "", page: 1, perPage: 25 });
  const users = useUsers(filters);
  const pagination = users.data?.pagination;
  const columns: Column<StaffUser>[] = [
    {
      key: "name",
      header: "Name",
      cell: (user) => (
        <span className="flex items-center gap-3">
          <Avatar name={user.name} />
          <span className="min-w-0">
            <span className="block">{user.name}</span>
            <span className="block truncate text-xs font-normal text-muted-foreground">{[formatPhone(user.phone), user.email].filter(Boolean).join(" · ")}</span>
          </span>
        </span>
      ),
    },
    {
      key: "roles",
      header: "Roles",
      cell: (user) => (
        <span className="flex flex-wrap gap-1.5">
          {user.roles.map((role) => (
            <Badge key={role.id} variant="secondary">
              {role.name}
            </Badge>
          ))}
        </span>
      ),
    },
    {
      key: "status",
      header: "Status",
      cell: (user) =>
        !user.is_active ? <Badge variant="muted">Disabled</Badge> : user.must_change_password ? <Badge variant="warning">New password needed</Badge> : <Badge variant="success">Active</Badge>,
    },
    { key: "login", header: "Last signed in", hideBelow: "md", cell: (user) => <span className="text-xs text-muted-foreground">{formatDateTime(user.last_login_at)}</span> },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <form
          role="search"
          className="flex flex-1 gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            setFilters((current) => ({ ...current, q: search.trim(), page: 1 }));
          }}
        >
          <label htmlFor="staff-search" className="sr-only">
            Search staff
          </label>
          <div className="relative w-full sm:max-w-sm">
            <Search className="pointer-events-none absolute top-3.5 left-3.5 size-[17px] text-muted-foreground" aria-hidden />
            <Input id="staff-search" placeholder="Search by name, phone or email" value={search} onChange={(event) => setSearch(event.target.value)} className="pl-10" />
          </div>
          <Button type="submit" variant="outline">
            Search
          </Button>
        </form>
        <AddStaffDialog />
      </div>

      <Segmented label="Status" className="self-start">
        {STATUSES.map((status) => (
          <SegmentedButton key={status.key || "all"} active={filters.status === status.key} onClick={() => setFilters((current) => ({ ...current, status: status.key, page: 1 }))}>
            {status.label}
          </SegmentedButton>
        ))}
      </Segmented>

      {users.isError ? <Alert variant="destructive">{users.error.message}</Alert> : null}

      <DataTable
        label="Staff"
        columns={columns}
        rows={users.data?.users}
        rowKey={(user) => user.id}
        rowHref={(user) => `/admin/users/edit/?id=${user.id}`}
        loading={users.isPending || users.isPlaceholderData}
        empty={{ icon: UserRound, title: "Nobody matches this search" }}
        footer={
          <Pager
            pagination={pagination}
            onPage={(page) => setFilters((current) => ({ ...current, page }))}
            onPageSize={(perPage) => setFilters((current) => ({ ...current, perPage, page: 1 }))}
            noun="staff member"
          />
        }
      />
    </div>
  );
}
