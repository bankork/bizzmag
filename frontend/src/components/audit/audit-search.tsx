"use client";

import Link from "next/link";
import { useState } from "react";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Skeleton } from "@/components/ui/skeleton";
import { useUsers } from "@/lib/api/admin";
import { useAudit, useAuditActions } from "@/lib/api/reporting";
import type { AuditFilters } from "@/lib/api/types";
import { formatDateTime } from "@/lib/format";

const GROUPS: { value: string; label: string }[] = [
  { value: "payment.", label: "All payments" },
  { value: "refund.", label: "All refunds" },
  { value: "invoice.", label: "All bills" },
  { value: "discount.", label: "All discounts" },
  { value: "closing.", label: "All end-of-day steps" },
  { value: "user.", label: "All staff account changes" },
  { value: "auth.", label: "All sign-ins and passwords" },
];

/**
 * Admin › Audit (FR-AUD-007, FR-AUD-008): every recorded action, searched by
 * date, person, action and visit reference, newest first. Read-only.
 */
export function AuditSearch() {
  const [draft, setDraft] = useState<AuditFilters>({});
  const [filters, setFilters] = useState<AuditFilters>({});
  const audit = useAudit(filters);
  const actions = useAuditActions();
  const people = useUsers({});

  function search(event: React.FormEvent) {
    event.preventDefault();
    setFilters({ ...draft, page: 1 });
  }

  return (
    <div className="space-y-4">
      <form className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-3" onSubmit={search} aria-label="Search the audit log">
        <label className="space-y-1 text-sm">
          <span className="block">From</span>
          <Input type="date" value={draft.from ?? ""} onChange={(event) => setDraft({ ...draft, from: event.target.value || undefined })} />
        </label>
        <label className="space-y-1 text-sm">
          <span className="block">To</span>
          <Input type="date" value={draft.to ?? ""} onChange={(event) => setDraft({ ...draft, to: event.target.value || undefined })} />
        </label>
        <label className="space-y-1 text-sm">
          <span className="block">Person</span>
          <NativeSelect value={draft.actor_id ?? ""} onChange={(event) => setDraft({ ...draft, actor_id: event.target.value ? Number(event.target.value) : undefined })}>
            <option value="">Anyone</option>
            {people.data?.users.map((user) => (
              <option key={user.id} value={user.id}>
                {user.name}
              </option>
            ))}
          </NativeSelect>
        </label>
        <label className="space-y-1 text-sm">
          <span className="block">Action</span>
          <NativeSelect value={draft.action ?? ""} onChange={(event) => setDraft({ ...draft, action: event.target.value || undefined })}>
            <option value="">Any action</option>
            <optgroup label="Groups">
              {GROUPS.map((group) => (
                <option key={group.value} value={group.value}>
                  {group.label}
                </option>
              ))}
            </optgroup>
            <optgroup label="One action">
              {(actions.data ?? []).map((action) => (
                <option key={action.action} value={action.action}>
                  {action.label}
                </option>
              ))}
            </optgroup>
          </NativeSelect>
        </label>
        <label className="space-y-1 text-sm">
          <span className="block">Visit reference</span>
          <Input placeholder="V-261203-014" value={draft.order_reference ?? ""} onChange={(event) => setDraft({ ...draft, order_reference: event.target.value || undefined })} />
        </label>
        <div className="flex items-end gap-2">
          <Button type="submit">Search</Button>
          <Button
            type="button"
            variant="outline"
            onClick={() => {
              setDraft({});
              setFilters({});
            }}
          >
            Clear
          </Button>
        </div>
      </form>

      {audit.isError ? <Alert variant="destructive">{audit.error.message}</Alert> : null}
      {audit.isPending ? <Skeleton className="h-72 w-full" /> : null}
      {audit.data?.items.length === 0 ? <p className="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground">Nothing found.</p> : null}

      {audit.data && audit.data.items.length > 0 ? (
        <>
          <ul className="divide-y rounded-xl border bg-card text-sm" aria-label="Audit results">
            {audit.data.items.map((item) => (
              <li key={item.id} className="flex flex-col gap-0.5 p-3 sm:flex-row sm:justify-between sm:gap-4">
                <span className="min-w-0">
                  <span className="font-medium">{item.label}</span>
                  {item.sod_exempt ? (
                    <Badge variant="warning" className="ml-2">
                      Owner, own record
                    </Badge>
                  ) : null}
                  {item.detail ? <span className="text-muted-foreground">: {item.detail}</span> : null}
                  {item.reason ? <span className="block text-muted-foreground">Reason: {item.reason}</span> : null}
                </span>
                <span className="shrink-0 text-xs text-muted-foreground">
                  {item.actor ?? "System"} · {formatDateTime(item.at)}
                  {item.order_id ? (
                    <>
                      {" "}
                      ·{" "}
                      <Link href={`/desk/visit/?id=${item.order_id}`} className="underline-offset-4 hover:underline">
                        visit
                      </Link>
                    </>
                  ) : null}
                </span>
              </li>
            ))}
          </ul>
          <div className="flex items-center justify-between gap-2">
            <Button type="button" variant="outline" size="sm" disabled={(filters.page ?? 1) <= 1} onClick={() => setFilters({ ...filters, page: (filters.page ?? 1) - 1 })}>
              Newer
            </Button>
            <span className="text-xs text-muted-foreground">Page {audit.data.page}</span>
            <Button type="button" variant="outline" size="sm" disabled={!audit.data.has_more} onClick={() => setFilters({ ...filters, page: (filters.page ?? 1) + 1 })}>
              Older
            </Button>
          </div>
        </>
      ) : null}
    </div>
  );
}
