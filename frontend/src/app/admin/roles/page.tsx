import type { Metadata } from "next";
import { Suspense } from "react";
import { RoleList } from "@/components/admin/role-list";
import { AreaShell } from "@/components/shared/area-shell";
import { RecordSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Roles" };

export default function RolesPage() {
  return (
    <AreaShell area="admin" title="Roles" subtitle="What each role may do. Menus show only what a person may open, and the server refuses everything else." permissions={["role.manage"]}>
      <Suspense fallback={<RecordSkeleton />}>
        <RoleList />
      </Suspense>
    </AreaShell>
  );
}
