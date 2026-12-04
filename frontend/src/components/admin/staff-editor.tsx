"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useForm, useWatch } from "react-hook-form";
import { ArrowLeft, KeyRound, Scissors, UserCheck, UserX } from "lucide-react";
import { cn } from "cn";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { StaffFormFields, STAFF_SERVER_FIELDS, type StaffDetails } from "@/components/admin/staff-form-fields";
import { DataTable, Pager, usePaging, type Column } from "@/components/shared/data-table";
import { initials, StatCard, StatGrid, UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { useRoles, useUser, useUserMutation } from "@/lib/api/admin";
import { usePersonPerformance, usePersonWork } from "@/lib/api/bonuses";
import { useAudit } from "@/lib/api/reporting";
import { apiFetch } from "@/lib/api/client";
import { ApiError } from "@/lib/api/errors";
import type { MyWork, StaffUser } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatBasisPoints, formatDateTime, formatPhone } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { temporaryPassword } from "@/lib/temporary-password";

export function StaffEditor() {
  const params = useSearchParams();
  const id = Number(params.get("id"));
  const user = useUser(Number.isInteger(id) && id > 0 ? id : null);

  if (!Number.isInteger(id) || id <= 0 || user.isError) {
    return (
      <Alert variant="destructive">
        {user.error instanceof ApiError && user.error.code !== "NOT_FOUND" ? user.error.message : "This staff member was not found."}{" "}
        <Link href="/admin/users/" className="underline">
          Back to staff
        </Link>
      </Alert>
    );
  }

  if (!user.data) {
    return <Skeleton className="h-64 w-full" />;
  }

  return <Editor key={user.data.id} user={user.data} />;
}

type ProfileTab = "overview" | "work" | "details" | "activity";

function Editor({ user }: { user: StaffUser }) {
  const auth = useAuth();
  const isSelf = auth.me?.user.id === user.id;
  const canAssignRoles = auth.can("role.manage");
  const employeeId = user.employee_profile?.id ?? null;
  const canSeeWork = employeeId !== null && auth.can("report.team");
  const [tab, setTab] = useState<ProfileTab>(canSeeWork ? "overview" : "details");
  const [resetPassword, setResetPassword] = useState<string | null>(null);
  const month = usePersonPerformance(canSeeWork ? employeeId : null, { period: "month" });
  const person = month.data?.person;
  const tabs: { key: ProfileTab; label: string; show: boolean }[] = [
    { key: "overview", label: "Overview", show: canSeeWork },
    { key: "work", label: "Work", show: canSeeWork },
    { key: "details", label: "Details and roles", show: true },
    { key: "activity", label: "Activity", show: auth.can("audit.view") },
  ];
  const status = !user.is_active
    ? { label: `Disabled${user.disabled_at ? ` ${formatDateTime(user.disabled_at)}` : ""}`, className: "bg-[#f6f3f8] text-[#5a4e60]" }
    : user.must_change_password
      ? { label: "Must choose a new password", className: "bg-warning-soft text-warning" }
      : { label: "Active", className: "bg-success-soft text-success" };
  const meta = [
    user.employee_profile?.job_title,
    formatPhone(user.phone) || null,
    user.email,
    user.created_at ? `joined ${new Intl.DateTimeFormat("en-NG", { month: "long", year: "numeric", timeZone: "Africa/Lagos" }).format(new Date(user.created_at))}` : null,
    `last signed in ${user.last_login_at ? formatDateTime(user.last_login_at) : "never"}`,
  ].filter(Boolean);

  return (
    <div className="flex flex-col gap-5">
      <Link href="/admin/users/" className="inline-flex items-center gap-1 self-start text-[13px] font-semibold text-primary hover:underline">
        <ArrowLeft className="size-4" aria-hidden />
        All staff
      </Link>

      <section aria-label="Profile" className="overflow-hidden rounded-[20px] border bg-card">
        <div className="relative h-[88px] overflow-hidden bg-[#2a1433]">
          <span aria-hidden className="absolute -top-24 right-10 size-[260px] rounded-full border border-gold/30" />
        </div>
        <div className="flex flex-col gap-3.5 px-6 pb-[22px]">
          <span className="relative z-10 -mt-[46px] flex size-[92px] items-center justify-center rounded-[26px] border-4 border-card bg-[#f3eef7] font-heading text-[32px] font-extrabold text-primary">{initials(user.name)}</span>
          <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="min-w-0">
              <div className="flex flex-wrap items-center gap-2.5">
                <h1 className="font-heading text-[28px] font-extrabold tracking-[-0.02em]">{user.name}</h1>
                {user.roles.map((role) => (
                  <span key={role.id} className="rounded-full bg-[#f3eef7] px-2.5 py-0.5 text-xs font-semibold text-primary">
                    {role.name}
                  </span>
                ))}
                <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-semibold", status.className)}>{status.label}</span>
              </div>
              <p className="mt-1 text-[13px] text-muted-foreground">{meta.join(" · ")}</p>
            </div>
            <div className="flex flex-wrap gap-2.5">
              {!isSelf ? <AccessActions user={user} onReset={setResetPassword} /> : null}
              <Button type="button" onClick={() => setTab("details")}>
                Edit details
              </Button>
            </div>
          </div>
        </div>
      </section>

      {resetPassword ? (
        <Alert variant="success">
          New temporary password: <strong className="font-mono select-all">{resetPassword}</strong>
          <span className="mt-1 block">Tell them in person. It is shown once. They were signed out and must choose a new password.</span>
        </Alert>
      ) : null}
      {isSelf ? <Alert variant="info">This is your own account. Change your password in My account.</Alert> : null}

      {canSeeWork ? (
        <StatGrid label="Figures">
          <StatCard label="Services this month" value={person ? person.services : "-"} note={person ? `${person.provisional.services} more not billed yet` : " "} featured />
          <StatCard label="With a team" value={person ? person.collaborative : "-"} note={person ? `${person.solo} on their own` : " "} />
          <StatCard label="Credited this month" value={person ? formatKobo(person.allocated_kobo) : "-"} note="Their share of billed work" />
          <StatCard label="Customers served" value={person ? person.customers : "-"} note="This month" />
        </StatGrid>
      ) : null}

      <UnderlineTabs label="Staff member">
        {tabs
          .filter((candidate) => candidate.show)
          .map((candidate) => (
            <UnderlineTab key={candidate.key} active={tab === candidate.key} onClick={() => setTab(candidate.key)}>
              {candidate.label}
            </UnderlineTab>
          ))}
      </UnderlineTabs>

      {tab === "overview" && canSeeWork ? <Overview employeeId={employeeId} /> : null}
      {tab === "work" && canSeeWork ? <WorkTable employeeId={employeeId} /> : null}
      {tab === "details" ? (
        <div className="flex flex-col gap-5">
          <DetailsCard user={user} />
          {canAssignRoles ? <RolesCard user={user} /> : null}
        </div>
      ) : null}
      {tab === "activity" ? <Activity userId={user.id} /> : null}
    </div>
  );
}

function Overview({ employeeId }: { employeeId: number }) {
  const performance = usePersonPerformance(employeeId, { period: "month" });
  const person = performance.data?.person;
  const weeks = person?.weeks ?? [];
  const highest = Math.max(1, ...weeks.map((week) => week.services));

  if (performance.isPending) {
    return <Skeleton className="h-64 rounded-[18px]" />;
  }

  return (
    <div className="grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
      <section className="flex flex-col gap-3.5 rounded-[18px] border bg-card p-5">
        <div className="flex items-baseline justify-between gap-3">
          <h2 className="font-heading text-[17px] font-bold">Services by week</h2>
          <span className="text-[13px] text-muted-foreground">Last {weeks.length} weeks</span>
        </div>
        <div role="img" aria-label={`Services per week: ${weeks.map((week) => week.services).join(", ")}`} className="flex h-[180px] items-end gap-3">
          {weeks.map((week, index) => (
            <div key={week.start} className="flex h-full flex-1 flex-col items-center justify-end gap-1.5">
              <span className="text-[11px] font-bold tabular-nums">{week.services}</span>
              <span className={cn("block w-full max-w-10 rounded-[10px_10px_4px_4px]", index === weeks.length - 1 ? "bg-gold" : "bg-[#e3d6ec]")} style={{ height: `${Math.max(4, Math.round((week.services / highest) * 130))}px` }} />
              <span className="text-[11px] whitespace-nowrap text-muted-foreground">{shortDay(week.start)}</span>
            </div>
          ))}
        </div>
      </section>
      <section className="flex flex-col gap-3 rounded-[18px] border bg-card p-5">
        <h2 className="font-heading text-[17px] font-bold">What they did most this month</h2>
        {person && person.by_service.length > 0 ? (
          <div className="flex flex-wrap gap-1.5">
            {person.by_service.slice(0, 8).map((service) => (
              <span key={service.id} className="rounded-full bg-[#faf1da] px-2.5 py-1 text-xs font-semibold text-[#6e5214]">
                {service.name} <span className="text-[#8c6a1c]">{service.services}</span>
              </span>
            ))}
          </div>
        ) : (
          <p className="text-sm text-muted-foreground">No billed services this month yet.</p>
        )}
        <div className="h-px bg-[#f0ebf3]" />
        <h2 className="font-heading text-[17px] font-bold">By category</h2>
        {person?.by_category.map((category) => (
          <div key={category.id} className="flex items-center justify-between text-[13px]">
            <span className="font-semibold">{category.name}</span>
            <span className="font-bold text-primary">{category.services}</span>
          </div>
        ))}
      </section>
    </div>
  );
}

function WorkTable({ employeeId }: { employeeId: number }) {
  const paging = usePaging(10);
  const work = usePersonWork(employeeId, paging.query);
  const columns: Column<MyWork>[] = [
    { key: "date", header: "Date", cell: (entry) => <span className="font-normal">{formatDateTime(entry.submitted_at)}</span> },
    { key: "visit", header: "Visit", cell: (entry) => <span className="font-semibold text-primary tabular-nums">{entry.order.reference}</span> },
    { key: "service", header: "Service", cell: (entry) => <span className="font-medium">{entry.item_name}</span> },
    {
      key: "with",
      header: "With",
      hideBelow: "md",
      cell: (entry) =>
        entry.contributors
          .filter((person) => person.employee_id !== employeeId)
          .map((person) => person.name.split(/\s+/)[0])
          .join(", ") || "On their own",
    },
    { key: "share", header: "Share", align: "right", cell: (entry) => <span className="font-bold text-gold-text">{entry.my_share_bp !== null ? formatBasisPoints(entry.my_share_bp) : "-"}</span> },
  ];

  return (
    <DataTable
      label="Work"
      columns={columns}
      rows={work.data?.items}
      rowKey={(entry) => entry.id}
      rowHref={(entry) => `/admin/visit/?id=${entry.order.id}`}
      loading={work.isPending || work.isPlaceholderData}
      empty={{ icon: Scissors, title: "No work recorded yet" }}
      footer={<Pager pagination={work.data?.pagination} onPage={paging.onPage} onPageSize={paging.onPageSize} noun="service" />}
    />
  );
}

function Activity({ userId }: { userId: number }) {
  const [page, setPage] = useState(1);
  const audit = useAudit({ actor_id: userId, page, per_page: 15 });

  if (audit.isPending) {
    return <Skeleton className="h-64 rounded-[18px]" />;
  }

  if (audit.isError) {
    return <Alert variant="destructive">{audit.error.message}</Alert>;
  }

  return (
    <section className="flex flex-col gap-4 rounded-[18px] border bg-card p-6">
      {audit.data.items.length === 0 ? <p className="text-sm text-muted-foreground">Nothing recorded yet.</p> : null}
      <ol aria-label="Activity" className="flex flex-col gap-[18px] border-l-2 border-[#efe8f4] pl-[22px]">
        {audit.data.items.map((item) => (
          <li key={item.id} className="relative">
            <span aria-hidden className="absolute top-1 -left-[30px] size-3 rounded-full border-2 border-primary bg-card" />
            <p className="font-semibold">{item.label}</p>
            {item.detail ? <p className="text-[13px] text-[#3d3342]">{item.detail}</p> : null}
            <p className="text-xs text-muted-foreground">
              {item.actor ?? "System"} · {formatDateTime(item.at)}
              {item.reason ? ` · "${item.reason}"` : ""}
            </p>
          </li>
        ))}
      </ol>
      <Pager pagination={audit.data.pagination} onPage={setPage} noun="entry" />
    </section>
  );
}

/** "2026-11-30" -> "30 Nov". */
function shortDay(day: string): string {
  const [year, month, date] = day.split("-").map(Number);

  return new Intl.DateTimeFormat("en-NG", { day: "numeric", month: "short", timeZone: "UTC" }).format(new Date(Date.UTC(year, month - 1, date)));
}

function toForm(user: StaffUser): StaffDetails {
  return {
    name: user.name,
    email: user.email ?? "",
    phone: formatPhone(user.phone),
    does_salon_work: user.employee_profile?.is_active ?? false,
    display_name: user.employee_profile?.display_name ?? user.name.split(" ")[0],
    job_title: user.employee_profile?.job_title ?? "",
    role_ids: user.roles.map((role) => String(role.id)),
    password: "",
  };
}

function DetailsCard({ user }: { user: StaffUser }) {
  const [failure, setFailure] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);
  const form = useForm<StaffDetails>({ defaultValues: toForm(user) });
  const { errors, isSubmitting, isDirty } = form.formState;
  const doesSalonWork = useWatch({ control: form.control, name: "does_salon_work" });

  const save = useUserMutation(async (values: StaffDetails) => {
    const hadProfile = user.employee_profile !== null;
    const body = {
      name: values.name.trim(),
      email: values.email.trim() || null,
      phone: values.phone.trim() || null,
      employee_profile:
        values.does_salon_work || hadProfile
          ? { display_name: values.display_name.trim() || values.name.trim().split(" ")[0], job_title: values.job_title.trim() || null, is_active: values.does_salon_work }
          : null,
    };

    return (await apiFetch<StaffUser>(`users/${user.id}`, { method: "PATCH", body })).data;
  });

  useEffect(() => {
    form.reset(toForm(user));
  }, [user, form]);

  async function onSubmit(values: StaffDetails) {
    setFailure(null);
    setSaved(false);

    try {
      await save.mutateAsync(values);
      setSaved(true);
    } catch (error) {
      if (!(error instanceof ApiError)) {
        setFailure("Something went wrong. Please try again.");

        return;
      }

      for (const [field, messages] of Object.entries(error.fields)) {
        const target = STAFF_SERVER_FIELDS[field as keyof typeof STAFF_SERVER_FIELDS];

        if (target) {
          form.setError(target, { type: "server", message: messages[0] });
        }
      }

      setFailure(Object.keys(error.fields).length > 0 ? null : error.message);
    }
  }

  return (
    <Card>
      <form noValidate onSubmit={form.handleSubmit(onSubmit)}>
        <CardHeader>
          <CardTitle>Details</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          {failure ? <Alert variant="destructive">{failure}</Alert> : null}
          {saved && !isDirty ? <Alert variant="success">Saved.</Alert> : null}
          <StaffFormFields register={form.register} errors={errors} doesSalonWork={doesSalonWork} />
        </CardContent>
        <CardFooter>
          <Button type="submit" disabled={isSubmitting || !isDirty}>
            {isSubmitting ? "Saving..." : "Save details"}
          </Button>
        </CardFooter>
      </form>
    </Card>
  );
}

function RolesCard({ user }: { user: StaffUser }) {
  const roles = useRoles();
  const [selected, setSelected] = useState<number[]>(user.roles.map((role) => role.id));
  const [failure, setFailure] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);
  const unchanged = [...selected].sort().join() === user.roles.map((role) => role.id).sort().join();

  const save = useUserMutation(async (roleIds: number[]) => (await apiFetch<StaffUser>(`users/${user.id}/roles`, { method: "PUT", body: { role_ids: roleIds } })).data);

  async function submit() {
    setFailure(null);
    setSaved(false);

    try {
      await save.mutateAsync(selected);
      setSaved(true);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>Roles</CardTitle>
        <CardDescription>A person can hold several roles. They can do everything any of their roles allows.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {failure ? <Alert variant="destructive">{failure}</Alert> : null}
        {saved && unchanged ? <Alert variant="success">Roles saved. The change applies to their next action.</Alert> : null}
        {roles.isPending ? <Skeleton className="h-24 w-full" /> : null}
        <div className="grid gap-2 sm:grid-cols-2">
          {roles.data?.map((role) => (
            <label key={role.id} className="flex items-start gap-2 rounded-lg border p-3 text-sm has-checked:border-primary">
              <input
                type="checkbox"
                className="mt-0.5 size-4 accent-primary"
                checked={selected.includes(role.id)}
                onChange={(event) => setSelected((current) => (event.target.checked ? [...current, role.id] : current.filter((roleId) => roleId !== role.id)))}
              />
              <span>
                <span className="font-medium">{role.name}</span>
                {role.description ? <span className="block text-xs text-muted-foreground">{role.description}</span> : null}
              </span>
            </label>
          ))}
        </div>
      </CardContent>
      <CardFooter>
        <Button onClick={submit} disabled={save.isPending || unchanged || selected.length === 0}>
          {save.isPending ? "Saving..." : "Save roles"}
        </Button>
        {selected.length === 0 ? <span className="text-sm text-muted-foreground">Choose at least one role.</span> : null}
      </CardFooter>
    </Card>
  );
}

/** Reset the password, or disable or enable the account. Nobody is ever deleted: disabling keeps everything they did in every report. */
function AccessActions({ user, onReset }: { user: StaffUser; onReset: (password: string) => void }) {
  const [reason, setReason] = useState("");
  const [password, setPassword] = useState(temporaryPassword);

  const disable = useUserMutation(async () => (await apiFetch<StaffUser>(`users/${user.id}/disable`, { method: "POST", body: { reason: reason.trim() || null } })).data);
  const enable = useUserMutation(async () => (await apiFetch<StaffUser>(`users/${user.id}/enable`, { method: "POST" })).data);
  const reset = useUserMutation(async (newPassword: string) => (await apiFetch<StaffUser>(`users/${user.id}/reset-password`, { method: "POST", body: { password: newPassword } })).data);

  return (
    <>
          {user.is_active ? (
            <ConfirmDialog
              trigger={
                <>
                  <KeyRound aria-hidden />
                  Reset password
                </>
              }
              title={`Reset ${user.name}'s password?`}
              description="They will be signed out everywhere and must choose a new password when they next sign in."
              confirmLabel="Reset password"
              onConfirm={async () => {
                await reset.mutateAsync(password);
                onReset(password);
                setPassword(temporaryPassword());
              }}
            >
              <label htmlFor="temporary-password" className="text-sm font-medium">
                Temporary password
              </label>
              <Input id="temporary-password" value={password} onChange={(event) => setPassword(event.target.value)} spellCheck={false} />
            </ConfirmDialog>
          ) : null}

          {user.is_active ? (
            <ConfirmDialog
              destructive
              trigger={
                <>
                  <UserX aria-hidden />
                  Disable
                </>
              }
              title={`Disable ${user.name}?`}
              description="They are signed out at once and cannot sign in. Their past work stays in every report."
              confirmLabel="Disable"
              onConfirm={async () => {
                await disable.mutateAsync(undefined);
              }}
            >
              <label htmlFor="disable-reason" className="text-sm font-medium">
                Reason (optional)
              </label>
              <Textarea id="disable-reason" value={reason} onChange={(event) => setReason(event.target.value)} placeholder="For example: left the salon" />
            </ConfirmDialog>
          ) : (
            <ConfirmDialog
              trigger={
                <>
                  <UserCheck aria-hidden />
                  Enable
                </>
              }
              title={`Enable ${user.name}?`}
              description="They can sign in again with their current password."
              confirmLabel="Enable"
              onConfirm={async () => {
                await enable.mutateAsync(undefined);
              }}
            />
          )}
    </>
  );
}
