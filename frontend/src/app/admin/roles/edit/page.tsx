import type { Metadata } from "next";
import { Suspense } from "react";
import { RoleEditor } from "@/components/admin/role-editor";
import { AreaShell } from "@/components/shared/area-shell";
import { RecordSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Role" };

export default function EditRolePage() {
  return (
    <AreaShell area="admin" title="Roles" permissions={["role.manage"]}>
      <Suspense fallback={<RecordSkeleton />}>
        <RoleEditor />
      </Suspense>
    </AreaShell>
  );
}
