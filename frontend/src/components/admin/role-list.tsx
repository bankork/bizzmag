"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { Plus } from "lucide-react";
import { cn } from "cn";
import { RoleForm } from "@/components/admin/role-editor";
import { initials } from "@/components/shared/kit";
import { Alert } from "@/components/ui/alert";
import { Skeleton } from "@/components/ui/skeleton";
import { usePermissionCatalogue, useRoles } from "@/lib/api/admin";

/**
 * Admin › Roles (the bizzmag design): every role on the left with how many
 * people hold it, and the chosen one open beside it. Menus show only what
 * a person may open, and the server refuses everything else.
 */
export function RoleList() {
  const params = useSearchParams();
  const router = useRouter();
  const roles = useRoles();
  const catalogue = usePermissionCatalogue();
  const [resets, setResets] = useState(0);
  const requested = Number(params.get("id"));
  const role = roles.data?.find((candidate) => candidate.id === requested) ?? roles.data?.[0];

  if (roles.isError || catalogue.isError) {
    return <Alert variant="destructive">{(roles.error ?? catalogue.error)?.message}</Alert>;
  }

  return (
    <div className="flex flex-wrap items-start gap-5">
      <nav aria-label="Roles" className="flex min-w-0 flex-[1_1_260px] flex-col gap-1 rounded-[18px] border bg-card p-2.5 lg:sticky lg:top-24 lg:max-w-[320px]">
        {roles.isPending
          ? Array.from({ length: 4 }, (_, index) => <Skeleton key={index} className="h-14" />)
          : roles.data.map((candidate) => {
              const current = candidate.id === role?.id;

              return (
                <button
                  key={candidate.id}
                  type="button"
                  aria-current={current ? "page" : undefined}
                  onClick={() => router.replace(`/admin/roles/?id=${candidate.id}`)}
                  className={cn("flex items-center gap-3 rounded-xl p-2.5 text-left", current ? "bg-[#f3eef7] shadow-[inset_3px_0_0_var(--primary)]" : "hover:bg-[#fbf8fd]")}
                >
                  <span className={cn("flex size-10 shrink-0 items-center justify-center rounded-xl text-[13px] font-bold", candidate.is_owner ? "bg-gold text-[#1e0e26]" : current ? "bg-primary text-white" : "bg-[#f3eef7] text-primary")}>{initials(candidate.name)}</span>
                  <span className="min-w-0">
                    <span className="block truncate font-bold">{candidate.name}</span>
                    <span className="block text-xs text-muted-foreground">
                      {candidate.users_count} {candidate.users_count === 1 ? "person" : "people"} · {candidate.permissions.length} permissions
                    </span>
                  </span>
                </button>
              );
            })}
        <Link href="/admin/roles/edit/" className="mt-1 flex h-11 items-center justify-center gap-2 rounded-xl border-[1.5px] border-dashed border-[#c9b4da] text-sm font-bold text-primary hover:bg-[#fbf8fd]">
          <Plus className="size-4" aria-hidden />
          New role
        </Link>
      </nav>

      <div className="min-w-0 flex-[999_1_560px]">
        {role && catalogue.data ? (
          <RoleForm key={`${role.id}-${resets}`} role={role} catalogue={catalogue.data} embedded onDiscard={() => setResets(resets + 1)} />
        ) : (
          <Skeleton className="h-96 rounded-[18px]" />
        )}
      </div>
    </div>
  );
}
