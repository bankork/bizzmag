import type { Metadata } from "next";
import Link from "next/link";
import { ShieldCheck } from "lucide-react";
import { AddStaffDialog } from "@/components/admin/add-staff-dialog";
import { StaffList } from "@/components/admin/staff-list";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Staff" };

export default function StaffPage() {
  return (
    <AreaShell
      area="admin"
      title="Staff"
      subtitle="Who can sign in, what they may do, and how much work they are credited with."
      permissions={["user.manage"]}
      actions={
        <>
          <Link href="/admin/roles/" className="inline-flex h-10 items-center gap-2 rounded-xl border border-input bg-card px-3.5 text-sm font-semibold text-accent-foreground hover:bg-muted">
            <ShieldCheck className="size-4" aria-hidden />
            Roles
          </Link>
          <AddStaffDialog />
        </>
      }
    >
      <StaffList />
    </AreaShell>
  );
}
