"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useMemo, useState } from "react";
import { ArrowLeft, Lock, Trash2 } from "lucide-react";
import { cn } from "cn";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { describedBy, FormField } from "@/components/shared/form-field";
import { Alert } from "@/components/ui/alert";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { usePermissionCatalogue, useRoleMutation, useRoles } from "@/lib/api/admin";
import { apiFetch } from "@/lib/api/client";
import { ApiError } from "@/lib/api/errors";
import type { PermissionDefinition, Role } from "@/lib/api/types";
import { formatBasisPoints, koboToNairaInput, parseNaira, parsePercent } from "@/lib/format";

export function RoleEditor() {
  const params = useSearchParams();
  const id = params.get("id");
  const roles = useRoles();
  const catalogue = usePermissionCatalogue();

  if (roles.isPending || catalogue.isPending) {
    return <Skeleton className="h-96 w-full" />;
  }

  if (roles.isError || catalogue.isError) {
    return <Alert variant="destructive">{(roles.error ?? catalogue.error)?.message}</Alert>;
  }

  const role = id === null ? null : (roles.data.find((candidate) => candidate.id === Number(id)) ?? undefined);

  if (role === undefined) {
    return (
      <Alert variant="destructive">
        This role was not found.{" "}
        <Link href="/admin/roles/" className="underline">
          Back to roles
        </Link>
      </Alert>
    );
  }

  return <RoleForm key={role?.id ?? "new"} role={role} catalogue={catalogue.data} />;
}

type Errors = Partial<Record<"name" | "description" | "percent" | "naira" | "permissions", string>>;

export function RoleForm({ role, catalogue, embedded = false, onDiscard }: { role: Role | null; catalogue: PermissionDefinition[]; embedded?: boolean; onDiscard?: () => void }) {
  const router = useRouter();
  const locked = role?.is_owner ?? false;
  const [name, setName] = useState(role?.name ?? "");
  const [description, setDescription] = useState(role?.description ?? "");
  const [percent, setPercent] = useState(role?.discount_cap_bp === null || role === null ? "" : trimPercent(role.discount_cap_bp));
  const [naira, setNaira] = useState(role?.discount_cap_kobo === null || role === null ? "" : koboToNairaInput(role.discount_cap_kobo));
  const [permissions, setPermissions] = useState<Set<string>>(new Set(role?.permissions ?? []));
  const [errors, setErrors] = useState<Errors>({});
  const [failure, setFailure] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);

  const dirty =
    role === null ||
    name !== role.name ||
    description !== (role.description ?? "") ||
    percent !== (role.discount_cap_bp === null ? "" : trimPercent(role.discount_cap_bp)) ||
    naira !== (role.discount_cap_kobo === null ? "" : koboToNairaInput(role.discount_cap_kobo)) ||
    permissions.size !== role.permissions.length ||
    role.permissions.some((permission) => !permissions.has(permission));

  const groups = useMemo(() => {
    const byGroup = new Map<string, PermissionDefinition[]>();

    for (const permission of catalogue) {
      byGroup.set(permission.group, [...(byGroup.get(permission.group) ?? []), permission]);
    }

    return [...byGroup.entries()];
  }, [catalogue]);

  const save = useRoleMutation(async (body: Record<string, unknown>) =>
    role === null ? (await apiFetch<Role>("roles", { method: "POST", body })).data : (await apiFetch<Role>(`roles/${role.id}`, { method: "PATCH", body })).data,
  );
  const remove = useRoleMutation(async () => {
    await apiFetch<null>(`roles/${role?.id}`, { method: "DELETE" });

    return null;
  });

  function toggle(permission: string, checked: boolean) {
    setPermissions((current) => {
      const next = new Set(current);

      if (checked) {
        next.add(permission);
      } else {
        next.delete(permission);
      }

      return next;
    });
  }

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setFailure(null);
    setSaved(false);

    const found: Errors = {};
    const percentBp = percent.trim() === "" ? null : parsePercent(percent);
    const capKobo = naira.trim() === "" ? null : parseNaira(naira);

    if (name.trim() === "") {
      found.name = "Enter a name for the role.";
    }

    if (percent.trim() !== "" && percentBp === null) {
      found.percent = "Enter a percentage from 0 to 100, for example 10.";
    }

    if (naira.trim() !== "" && capKobo === null) {
      found.naira = "Enter an amount in naira, for example 5,000.";
    }

    setErrors(found);

    if (Object.keys(found).length > 0) {
      return;
    }

    const body: Record<string, unknown> = { name: name.trim(), description: description.trim() || null, discount_cap_bp: percentBp, discount_cap_kobo: capKobo };

    if (!locked) {
      body.permissions = [...permissions];
    }

    try {
      const result = await save.mutateAsync(body);
      setSaved(true);

      if (role === null && result) {
        router.replace(`/admin/roles/edit/?id=${result.id}`);
      }
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.fields).length > 0) {
        setErrors({
          name: error.fieldMessage("name"),
          description: error.fieldMessage("description"),
          percent: error.fieldMessage("discount_cap_bp"),
          naira: error.fieldMessage("discount_cap_kobo"),
          permissions: error.fieldMessage("permissions"),
        });

        return;
      }

      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <form noValidate onSubmit={submit} className="flex flex-col gap-4 pb-24">
      {embedded ? null : (
        <Link href="/admin/roles/" className="inline-flex items-center gap-1 self-start text-[13px] font-semibold text-primary hover:underline">
          <ArrowLeft className="size-4" aria-hidden />
          All roles
        </Link>
      )}

      {failure ? <Alert variant="destructive">{failure}</Alert> : null}
      {saved && !dirty ? <Alert variant="success">Role saved. Changes apply to each person&apos;s next action.</Alert> : null}

      <section className="flex flex-col gap-4 rounded-[18px] border bg-card p-5">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0">
            <h2 className="font-heading text-[22px] font-extrabold">{role === null ? "New role" : role.name}</h2>
            <p className="text-muted-foreground">{role?.is_system ? "A default role. You can rename it and change what it allows, but not delete it." : role === null ? "Name it, set its discount limit, then choose what it may do." : (role.description ?? "A role you made.")}</p>
          </div>
          {role !== null ? (
            <span className="rounded-full bg-[#f3eef7] px-3 py-1 text-xs font-semibold text-primary">
              {role.users_count} {role.users_count === 1 ? "person" : "people"}
            </span>
          ) : null}
        </div>
        <div className="grid gap-4 sm:grid-cols-2">
          <FormField id="role-name" label="Name" error={errors.name}>
            <Input id="role-name" value={name} onChange={(event) => setName(event.target.value)} aria-invalid={errors.name ? true : undefined} aria-describedby={describedBy("role-name", undefined, errors.name)} />
          </FormField>
          <FormField id="role-description" label="Description (optional)" error={errors.description}>
            <Input id="role-description" value={description} onChange={(event) => setDescription(event.target.value)} />
          </FormField>
        </div>
      </section>

      {locked ? (
        <p role="note" className="flex items-center gap-2.5 rounded-xl border border-[#efe0bc] bg-[#faf6ec] px-3.5 py-3 text-[13px] text-[#6e5214]">
          <Lock className="size-4 shrink-0" aria-hidden />
          The Owner always has every permission, so the salon can never be locked out.
        </p>
      ) : null}

      <section className="flex flex-col gap-3 rounded-[18px] border bg-card p-5">
        <h3 className="font-heading text-base font-bold">Discount limits</h3>
        <p className="text-[13px] text-muted-foreground">Above these, the discount waits for a supervisor and the bill does not change. Leave a box empty for no limit. With several roles, the highest limit applies.</p>
        <div className="flex flex-wrap gap-3.5">
          <FormField id="cap-percent" label="Up to" hint={percent.trim() === "" ? "No percentage limit" : undefined} error={errors.percent}>
            <div className="relative w-[150px]">
              <Input id="cap-percent" inputMode="decimal" value={percent} onChange={(event) => setPercent(event.target.value)} className="pr-8 font-bold" aria-invalid={errors.percent ? true : undefined} aria-describedby={describedBy("cap-percent", percent.trim() === "" ? "hint" : undefined, errors.percent)} />
              <span className="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted-foreground">%</span>
            </div>
          </FormField>
          <FormField id="cap-naira" label="And at most, per bill" hint={naira.trim() === "" ? "No naira limit" : undefined} error={errors.naira}>
            <div className="relative w-[190px]">
              <span className="pointer-events-none absolute inset-y-0 left-0 flex w-9 items-center justify-center rounded-l-xl bg-[#f6f3f8] text-sm font-semibold text-muted-foreground">₦</span>
              <Input id="cap-naira" inputMode="decimal" value={naira} onChange={(event) => setNaira(event.target.value)} className="pl-11 font-bold" aria-invalid={errors.naira ? true : undefined} aria-describedby={describedBy("cap-naira", naira.trim() === "" ? "hint" : undefined, errors.naira)} />
            </div>
          </FormField>
        </div>
      </section>

      {errors.permissions ? <Alert variant="destructive">{errors.permissions}</Alert> : null}
      {groups.map(([group, items]) => (
        <section key={group} className="overflow-hidden rounded-[18px] border bg-card">
          <div className="flex items-center justify-between gap-3 bg-[#faf8fc] px-5 py-3.5">
            <h3 className="font-heading text-[15px] font-bold">{group}</h3>
            <span className="text-xs text-muted-foreground">
              {items.filter((permission) => permissions.has(permission.name)).length} of {items.length}
            </span>
          </div>
          <fieldset>
            <legend className="sr-only">{group}</legend>
            {items.map((permission) => (
              <label key={permission.name} className={cn("flex items-center gap-3 border-t border-[#f3eff6] px-5 py-3 text-sm", locked ? "cursor-default" : "cursor-pointer hover:bg-[#fbf8fd]")}>
                <input type="checkbox" className="size-5 shrink-0 accent-primary" checked={permissions.has(permission.name)} disabled={locked} onChange={(event) => toggle(permission.name, event.target.checked)} />
                <span className="min-w-0 flex-1 font-semibold">{permission.label}</span>
                {MONEY.test(permission.name) ? <span className="rounded-full bg-danger-soft px-2 py-0.5 text-[11px] font-bold text-[#a1202a]">Money</span> : null}
              </label>
            ))}
          </fieldset>
        </section>
      ))}

      {role !== null && !role.is_system ? (
        <div className="flex justify-end">
          <ConfirmDialog
            destructive
            trigger={
              <>
                <Trash2 aria-hidden />
                Delete role
              </>
            }
            title={`Delete ${role.name}?`}
            description={role.users_count > 0 ? `${role.users_count} people have this role. Give them another role first.` : "Nobody has this role. Deleting it cannot be undone."}
            confirmLabel="Delete role"
            onConfirm={async () => {
              await remove.mutateAsync(undefined);
              router.replace("/admin/roles/");
            }}
          />
        </div>
      ) : null}

      {dirty ? (
        <div role="region" aria-label="Unsaved changes" className="fixed inset-x-4 bottom-5 z-40 mx-auto flex max-w-2xl flex-wrap items-center gap-3 rounded-2xl bg-sidebar py-3 pr-3 pl-[18px] text-white shadow-[0_20px_40px_-16px_rgba(30,14,38,0.6)] md:left-[calc(15rem+1rem)] xl:left-[calc(16rem+1rem)]">
          <span aria-hidden className="size-2 rounded-full bg-gold" />
          <span className="flex-1 font-medium">{role === null ? "A new role, not saved yet" : `Changes to ${role.name} apply at their next click`}</span>
          {role !== null || onDiscard ? (
            <button type="button" onClick={() => (onDiscard ? onDiscard() : router.replace("/admin/roles/"))} className="h-10 rounded-[10px] bg-white/10 px-3.5 font-semibold">
              Discard
            </button>
          ) : null}
          <button type="submit" disabled={save.isPending} className="h-10 rounded-[10px] bg-gold px-4 font-bold text-[#1e0e26] disabled:opacity-70">
            {save.isPending ? "Saving..." : role === null ? "Create role" : "Save role"}
          </button>
        </div>
      ) : null}
    </form>
  );
}

/** Permissions that move or give away money get a small warning chip. */
const MONEY = /^(payment|refund|discount|transfer|invoice\.(void|amend)|bonus\.(pay|approve)|closing\.(approve|reopen))/;

function trimPercent(basisPoints: number): string {
  return formatBasisPoints(basisPoints).replace(/%$/, "");
}
