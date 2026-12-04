import type { Metadata } from "next";
import { Suspense } from "react";
import { StaffEditor } from "@/components/admin/staff-editor";
import { AreaShell } from "@/components/shared/area-shell";
import { RecordSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Staff member" };

export default function EditStaffPage() {
  return (
    <AreaShell area="admin" title="Staff member" permissions={["user.manage"]} hideTitle>
      <Suspense fallback={<RecordSkeleton />}>
        <StaffEditor />
      </Suspense>
    </AreaShell>
  );
}
