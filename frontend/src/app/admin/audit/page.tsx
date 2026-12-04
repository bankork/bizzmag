import type { Metadata } from "next";
import { AuditSearch } from "@/components/audit/audit-search";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Audit" };

export default function AuditPage() {
  return (
    <AreaShell area="admin" title="Audit log" permissions={["audit.view"]} hideTitle>
      <AuditSearch />
    </AreaShell>
  );
}
